<?php

declare(strict_types=1);

namespace App\Domains\Banking\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\BankStatementBatch;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Models\BankStatementMapper;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Support\Money;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use ZipArchive;

/**
 * Manages bank account metadata, configurable CSV/XLSX/OFX bank statement mappers,
 * statement parsers (including pure-PHP XLSX OOXML & OFX), and book-balance computation.
 */
final class BankAccountAndStatementService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogService $auditLog,
    ) {}

    public function registerBankAccount(
        int $companyId,
        string $bankName,
        string $accountNumber,
        ?int $accountId = null,
        ?int $branchId = null,
        ?string $ifscCode = null,
        ?string $swiftCode = null,
        string $accountType = 'CURRENT',
        string $currency = 'INR',
        ?string $upiVpa = null,
        ?string $upiMerchantName = null,
        string $upiMerchantCode = '5999',
        int $odLimitMinor = 0,
        bool $isDefault = false,
        string $actor = 'system',
    ): BankAccount {
        $type = strtoupper(trim($accountType));
        if (! in_array($type, ['CURRENT', 'SAVINGS', 'CC_OD', 'ESCROW'], true)) {
            throw new AccountingValidationException("Invalid account_type: {$accountType}");
        }

        return DB::transaction(function () use (
            $companyId, $bankName, $accountNumber, $accountId, $branchId,
            $ifscCode, $swiftCode, $type, $currency, $upiVpa, $upiMerchantName,
            $upiMerchantCode, $odLimitMinor, $isDefault, $actor
        ): BankAccount {
            $company = Company::query()->findOrFail($companyId);
            if ($branchId !== null) {
                Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
            }

            $curr = strtoupper(trim($currency ?: $company->base_currency));
            if ($accountId === null) {
                $groupCode = $type === 'CC_OD' ? 'BANK_OD' : 'BANK';
                $group = AccountGroup::query()
                    ->where('company_id', $companyId)
                    ->where('code', $groupCode)
                    ->firstOrFail();

                $nextCode = $this->allocateBankLedgerCode($companyId);
                $createdLedger = $this->ledger->createAccount(
                    companyId: $companyId,
                    groupId: $group->id,
                    code: $nextCode,
                    name: trim($bankName).' - '.substr(trim($accountNumber), -4),
                    normalBalance: $type === 'CC_OD' ? 'CR' : 'DR',
                    accountSubtype: 'BANK',
                    currency: $curr,
                    actor: $actor,
                );
                $accountId = $createdLedger->id;
            } else {
                $acct = Account::query()->with('group')->where('company_id', $companyId)->findOrFail($accountId);
                if (! in_array($acct->group->code, ['BANK', 'BANK_OD'], true)) {
                    throw new AccountingValidationException("Account {$acct->code} must belong to Bank Accounts or Bank OD group.");
                }
            }

            if ($isDefault) {
                BankAccount::query()->where('company_id', $companyId)->update(['is_default' => false]);
            }

            $bank = BankAccount::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'account_id' => $accountId,
                'bank_name' => trim($bankName),
                'account_number' => trim($accountNumber),
                'ifsc_code' => $ifscCode ? strtoupper(trim($ifscCode)) : null,
                'swift_code' => $swiftCode ? strtoupper(trim($swiftCode)) : null,
                'account_type' => $type,
                'currency' => $curr,
                'upi_vpa' => $upiVpa ? trim($upiVpa) : null,
                'upi_merchant_name' => $upiMerchantName ? trim($upiMerchantName) : $company->name,
                'upi_merchant_code' => trim($upiMerchantCode) ?: '5999',
                'od_limit_minor' => max(0, $odLimitMinor),
                'is_default' => $isDefault,
                'is_active' => true,
            ]);

            $this->auditLog->append($companyId, 'BANK_ACCOUNT', $bank->id, 'CREATE', $actor, after: $bank->toArray());

            return $bank->fresh(['account']);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listBankAccounts(int $companyId): array
    {
        $banks = BankAccount::query()
            ->where('company_id', $companyId)
            ->with('account')
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($banks as $bank) {
            $book = $this->computeBookBalanceMinor($companyId, $bank->account);
            $unmatched = BankStatementLine::query()
                ->where('bank_account_id', $bank->id)
                ->where('recon_status', 'UNMATCHED')
                ->count();
            $latestStmt = BankStatementLine::query()
                ->where('bank_account_id', $bank->id)
                ->whereNotNull('running_balance_minor')
                ->orderByDesc('txn_date')
                ->orderByDesc('id')
                ->first();

            $result[] = [
                'id' => $bank->id,
                'account_id' => $bank->account_id,
                'ledger_code' => $bank->account->code,
                'ledger_name' => $bank->account->name,
                'bank_name' => $bank->bank_name,
                'account_number' => $bank->account_number,
                'ifsc_code' => $bank->ifsc_code,
                'account_type' => $bank->account_type,
                'currency' => $bank->currency,
                'upi_vpa' => $bank->upi_vpa,
                'is_default' => $bank->is_default,
                'book_balance_minor' => $book,
                'latest_statement_balance_minor' => $latestStmt?->running_balance_minor,
                'unmatched_statement_lines' => $unmatched,
            ];
        }

        return $result;
    }

    public function computeBookBalanceMinor(int $companyId, Account $account): int
    {
        $openingSigned = $account->opening_balance_type === 'DR'
            ? (int) $account->opening_balance_minor
            : -(int) $account->opening_balance_minor;

        $totals = DB::table('ledger_entries as le')
            ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
            ->where('le.company_id', $companyId)
            ->where('le.account_id', $account->id)
            ->whereIn('v.status', ['POSTED', 'REVERSED'])
            ->where('v.is_non_posting', false)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN le.entry_type = 'DR' THEN le.base_amount_minor ELSE 0 END), 0) AS dr_minor,
                COALESCE(SUM(CASE WHEN le.entry_type = 'CR' THEN le.base_amount_minor ELSE 0 END), 0) AS cr_minor
            ")
            ->first();

        return $openingSigned + (int) $totals->dr_minor - (int) $totals->cr_minor;
    }

    public function seedDefaultBankMappers(int $companyId): void
    {
        $profiles = [
            [
                'profile_code' => 'HDFC_CSV',
                'bank_name' => 'HDFC Bank CSV',
                'source_format' => 'CSV',
                'date_column' => 'Date',
                'date_format' => 'd/m/Y',
                'narration_column' => 'Narration',
                'reference_column' => 'Chq./Ref.No.',
                'debit_column' => 'Withdrawal Amt.',
                'credit_column' => 'Deposit Amt.',
                'balance_column' => 'Closing Balance',
            ],
            [
                'profile_code' => 'ICICI_CSV',
                'bank_name' => 'ICICI Bank CSV',
                'source_format' => 'CSV',
                'date_column' => 'Transaction Date',
                'date_format' => 'd-m-Y',
                'narration_column' => 'Transaction Remarks',
                'reference_column' => 'Cheque Number',
                'debit_column' => 'Withdrawal Amount',
                'credit_column' => 'Deposit Amount',
                'balance_column' => 'Balance',
            ],
            [
                'profile_code' => 'SBI_CSV',
                'bank_name' => 'State Bank of India CSV',
                'source_format' => 'CSV',
                'date_column' => 'Txn Date',
                'date_format' => 'd M Y',
                'narration_column' => 'Description',
                'reference_column' => 'Ref No./Cheque No.',
                'debit_column' => 'Debit',
                'credit_column' => 'Credit',
                'balance_column' => 'Balance',
            ],
            [
                'profile_code' => 'GENERIC_SINGLE_AMT',
                'bank_name' => 'Generic Bank Statement',
                'source_format' => 'CSV',
                'date_column' => 'Date',
                'date_format' => 'Y-m-d',
                'narration_column' => 'Description',
                'reference_column' => 'Reference',
                'amount_column' => 'Amount',
                'dr_cr_indicator_column' => 'Type',
                'balance_column' => 'Balance',
            ],
            [
                'profile_code' => 'STANDARD_OFX',
                'bank_name' => 'Standard OFX/QFX Feed',
                'source_format' => 'OFX',
                'date_column' => 'DTPOSTED',
                'date_format' => 'Ymd',
                'narration_column' => 'MEMO',
                'reference_column' => 'FITID',
            ],
        ];

        foreach ($profiles as $profile) {
            BankStatementMapper::query()->firstOrCreate(
                ['company_id' => $companyId, 'profile_code' => $profile['profile_code']],
                $profile + ['skip_rows' => 0, 'delimiter' => ',']
            );
        }
    }

    public function createMapperProfile(int $companyId, array $attributes): BankStatementMapper
    {
        return BankStatementMapper::query()->updateOrCreate(
            ['company_id' => $companyId, 'profile_code' => strtoupper(trim((string) $attributes['profile_code']))],
            [
                'bank_name' => trim((string) $attributes['bank_name']),
                'source_format' => strtoupper(trim((string) ($attributes['source_format'] ?? 'CSV'))),
                'date_column' => trim((string) ($attributes['date_column'] ?? 'Date')),
                'date_format' => trim((string) ($attributes['date_format'] ?? 'Y-m-d')),
                'narration_column' => trim((string) ($attributes['narration_column'] ?? 'Narration')),
                'reference_column' => $attributes['reference_column'] ?? null,
                'debit_column' => $attributes['debit_column'] ?? null,
                'credit_column' => $attributes['credit_column'] ?? null,
                'amount_column' => $attributes['amount_column'] ?? null,
                'dr_cr_indicator_column' => $attributes['dr_cr_indicator_column'] ?? null,
                'balance_column' => $attributes['balance_column'] ?? null,
                'skip_rows' => (int) ($attributes['skip_rows'] ?? 0),
                'delimiter' => (string) ($attributes['delimiter'] ?? ','),
                'extra_config_json' => $attributes['extra_config_json'] ?? null,
            ]
        );
    }

    /**
     * Import raw CSV, XLSX binary, or OFX statement content into bank_statement_lines.
     *
     * @return array{batch: BankStatementBatch, imported_count: int, skipped_duplicates: int, lines: list<BankStatementLine>}
     */
    public function importStatementContent(
        int $companyId,
        int $bankAccountId,
        string $format,
        string $content,
        ?int $mapperId = null,
        ?string $fileName = null,
        bool $skipDuplicates = true,
        string $actor = 'system',
    ): array {
        $fmt = strtoupper(trim($format));
        if (! in_array($fmt, ['CSV', 'XLSX', 'OFX'], true)) {
            throw new AccountingValidationException("Unsupported statement format: {$format}");
        }

        $mapper = $mapperId !== null
            ? BankStatementMapper::query()->where('company_id', $companyId)->findOrFail($mapperId)
            : null;

        $normalized = match ($fmt) {
            'CSV' => $this->parseCsv($content, $mapper),
            'XLSX' => $this->parseXlsx($content, $mapper),
            'OFX' => $this->parseOfx($content),
        };

        return $this->persistNormalizedBatch(
            companyId: $companyId,
            bankAccountId: $bankAccountId,
            format: $fmt,
            rows: $normalized,
            mapperId: $mapper?->id,
            fileName: $fileName,
            checksum: hash('sha256', $content),
            skipDuplicates: $skipDuplicates,
            actor: $actor,
        );
    }

    /**
     * @param list<array{txn_date:string, value_date?:string|null, reference_no?:string|null, narration:string, direction:string, amount_minor:int, running_balance_minor?:int|null}> $rows
     * @return array{batch: BankStatementBatch, imported_count: int, skipped_duplicates: int, lines: list<BankStatementLine>}
     */
    public function importNormalizedLines(
        int $companyId,
        int $bankAccountId,
        array $rows,
        ?string $fileName = null,
        bool $skipDuplicates = true,
        string $actor = 'system',
    ): array {
        return $this->persistNormalizedBatch(
            companyId: $companyId,
            bankAccountId: $bankAccountId,
            format: 'MANUAL_ARRAY',
            rows: $rows,
            mapperId: null,
            fileName: $fileName,
            checksum: hash('sha256', (string) json_encode($rows)),
            skipDuplicates: $skipDuplicates,
            actor: $actor,
        );
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array{batch: BankStatementBatch, imported_count: int, skipped_duplicates: int, lines: list<BankStatementLine>}
     */
    private function persistNormalizedBatch(
        int $companyId,
        int $bankAccountId,
        string $format,
        array $rows,
        ?int $mapperId,
        ?string $fileName,
        ?string $checksum,
        bool $skipDuplicates,
        string $actor,
    ): array {
        if ($rows === []) {
            throw new AccountingValidationException('No valid bank statement lines found in import.');
        }

        return DB::transaction(function () use (
            $companyId, $bankAccountId, $format, $rows, $mapperId, $fileName, $checksum, $skipDuplicates, $actor
        ): array {
            BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);

            $dates = array_column($rows, 'txn_date');
            sort($dates);

            $batch = BankStatementBatch::query()->create([
                'company_id' => $companyId,
                'bank_account_id' => $bankAccountId,
                'mapper_id' => $mapperId,
                'source_format' => $format,
                'file_name' => $fileName,
                'file_checksum' => $checksum,
                'statement_from' => $dates[0],
                'statement_to' => $dates[count($dates) - 1],
                'total_lines' => 0,
                'matched_lines' => 0,
                'imported_by' => $actor,
            ]);

            $seenInBatch = [];
            $existingFingerprints = $skipDuplicates
                ? BankStatementLine::query()
                    ->where('bank_account_id', $bankAccountId)
                    ->pluck('line_fingerprint')
                    ->flip()
                    ->all()
                : [];

            $inserted = [];
            $skipped = 0;
            $lineNo = 0;

            foreach ($rows as $row) {
                $dir = strtoupper(trim((string) $row['direction']));
                if (! in_array($dir, ['DEPOSIT', 'WITHDRAWAL'], true)) {
                    throw new AccountingValidationException("Invalid statement direction: {$dir}");
                }
                $amountMinor = (int) $row['amount_minor'];
                if ($amountMinor <= 0) {
                    continue;
                }

                $ref = isset($row['reference_no']) && trim((string) $row['reference_no']) !== ''
                    ? trim((string) $row['reference_no'])
                    : null;
                $narration = mb_substr(trim((string) ($row['narration'] ?? 'Bank Entry')), 0, 500);
                $baseKey = implode('|', [$bankAccountId, $row['txn_date'], $dir, $amountMinor, $ref ?? '', $narration]);
                $occurrence = ($seenInBatch[$baseKey] ?? 0) + 1;
                $seenInBatch[$baseKey] = $occurrence;
                $fp = hash('sha256', "{$baseKey}#{$occurrence}");

                if ($skipDuplicates && isset($existingFingerprints[$fp])) {
                    $skipped++;
                    continue;
                }
                $existingFingerprints[$fp] = true;

                $lineNo++;
                $inserted[] = BankStatementLine::query()->create([
                    'company_id' => $companyId,
                    'bank_account_id' => $bankAccountId,
                    'batch_id' => $batch->id,
                    'line_no' => $lineNo,
                    'txn_date' => $row['txn_date'],
                    'value_date' => $row['value_date'] ?? $row['txn_date'],
                    'reference_no' => $ref,
                    'narration' => $narration,
                    'direction' => $dir,
                    'amount_minor' => $amountMinor,
                    'running_balance_minor' => isset($row['running_balance_minor']) ? (int) $row['running_balance_minor'] : null,
                    'line_fingerprint' => $fp,
                    'recon_status' => 'UNMATCHED',
                ]);
            }

            $batch->total_lines = $lineNo;
            $batch->save();

            $this->auditLog->append($companyId, 'BANK_STATEMENT_BATCH', $batch->id, 'IMPORT', $actor, after: [
                'imported_count' => $lineNo,
                'skipped_duplicates' => $skipped,
                'format' => $format,
            ]);

            return [
                'batch' => $batch->fresh(),
                'imported_count' => $lineNo,
                'skipped_duplicates' => $skipped,
                'lines' => $inserted,
            ];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseCsv(string $csvContent, ?BankStatementMapper $mapper): array
    {
        $clean = ltrim($csvContent, "\xEF\xBB\xBF");
        $rawLines = preg_split("/\r\n|\n|\r/", $clean) ?: [];
        $skip = $mapper?->skip_rows ?? 0;
        $delimiter = $mapper?->delimiter ?: ',';

        $rows = [];
        foreach (array_slice($rawLines, $skip) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = str_getcsv($line, $delimiter);
        }

        return $this->mapTabularRows($rows, $mapper);
    }

    /**
     * Pure-PHP XLSX (OOXML Zip + XML) statement parser supporting sharedStrings, inlineStr, and Excel serial dates.
     *
     * @return list<array<string, mixed>>
     */
    private function parseXlsx(string $binaryContent, ?BankStatementMapper $mapper): array
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'lc_xlsx_');
        if ($tmpPath === false) {
            throw new AccountingValidationException('Unable to create temp file for XLSX parsing.');
        }

        try {
            file_put_contents($tmpPath, $binaryContent);
            $zip = new ZipArchive;
            if ($zip->open($tmpPath) !== true) {
                throw new AccountingValidationException('Invalid XLSX archive.');
            }

            $sharedStrings = [];
            $ssXml = $zip->getFromName('xl/sharedStrings.xml');
            if ($ssXml !== false) {
                $sx = @simplexml_load_string($ssXml);
                if ($sx !== false) {
                    foreach ($sx->si as $si) {
                        if (isset($si->t)) {
                            $sharedStrings[] = (string) $si->t;
                        } else {
                            $text = '';
                            foreach ($si->r as $run) {
                                $text .= (string) $run->t;
                            }
                            $sharedStrings[] = $text;
                        }
                    }
                }
            }

            $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();

            if ($sheetXml === false) {
                throw new AccountingValidationException('XLSX archive missing xl/worksheets/sheet1.xml.');
            }

            $sheet = @simplexml_load_string($sheetXml);
            if ($sheet === false || ! isset($sheet->sheetData->row)) {
                throw new AccountingValidationException('Malformed XLSX worksheet XML.');
            }

            $table = [];
            foreach ($sheet->sheetData->row as $rowNode) {
                $rowCells = [];
                $colIdx = 0;
                foreach ($rowNode->c as $cell) {
                    $ref = (string) ($cell['r'] ?? '');
                    if ($ref !== '' && preg_match('/^([A-Z]+)\d+$/i', $ref, $m)) {
                        $colIdx = $this->excelColToIndex($m[1]);
                    }
                    $type = (string) ($cell['t'] ?? '');
                    if ($type === 's') {
                        $val = $sharedStrings[(int) $cell->v] ?? '';
                    } elseif ($type === 'inlineStr') {
                        $val = (string) ($cell->is->t ?? '');
                    } else {
                        $val = (string) ($cell->v ?? '');
                    }
                    $rowCells[$colIdx] = $val;
                    $colIdx++;
                }
                if ($rowCells !== []) {
                    $max = max(array_keys($rowCells));
                    $dense = [];
                    for ($i = 0; $i <= $max; $i++) {
                        $dense[] = $rowCells[$i] ?? '';
                    }
                    $table[] = $dense;
                }
            }

            $skip = $mapper?->skip_rows ?? 0;

            return $this->mapTabularRows(array_slice($table, $skip), $mapper);
        } finally {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    /**
     * @param list<list<string>> $rows
     * @return list<array<string, mixed>>
     */
    private function mapTabularRows(array $rows, ?BankStatementMapper $mapper): array
    {
        if (count($rows) < 2) {
            return [];
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $findCol = function (?string $preferred, array $fallbacks) use ($header): ?int {
            if ($preferred !== null && $preferred !== '') {
                $idx = array_search(strtolower(trim($preferred)), $header, true);
                if ($idx !== false) {
                    return (int) $idx;
                }
            }
            foreach ($fallbacks as $fb) {
                $idx = array_search(strtolower($fb), $header, true);
                if ($idx !== false) {
                    return (int) $idx;
                }
            }

            return null;
        };

        $dateCol = $findCol($mapper?->date_column, ['date', 'txn date', 'transaction date', 'value date']);
        $narrCol = $findCol($mapper?->narration_column, ['narration', 'description', 'transaction remarks', 'particulars']);
        $refCol = $findCol($mapper?->reference_column, ['chq./ref.no.', 'cheque number', 'ref no./cheque no.', 'reference', 'ref no', 'utr']);
        $drCol = $findCol($mapper?->debit_column, ['withdrawal amt.', 'withdrawal amount', 'debit', 'dr']);
        $crCol = $findCol($mapper?->credit_column, ['deposit amt.', 'deposit amount', 'credit', 'cr']);
        $amtCol = $findCol($mapper?->amount_column, ['amount']);
        $typeCol = $findCol($mapper?->dr_cr_indicator_column, ['type', 'dr/cr', 'drcr']);
        $balCol = $findCol($mapper?->balance_column, ['closing balance', 'balance']);

        if ($dateCol === null || ($drCol === null && $crCol === null && $amtCol === null)) {
            throw new AccountingValidationException('Unable to locate required Date or Amount/Debit/Credit columns in statement.');
        }

        $parsed = [];
        foreach (array_slice($rows, 1) as $row) {
            $rawDate = trim((string) ($row[$dateCol] ?? ''));
            if ($rawDate === '') {
                continue;
            }
            $txnDate = $this->parseStatementDate($rawDate, $mapper?->date_format);
            $narration = $narrCol !== null ? trim((string) ($row[$narrCol] ?? '')) : 'Bank Entry';
            $ref = $refCol !== null ? trim((string) ($row[$refCol] ?? '')) : null;
            $balMinor = ($balCol !== null && trim((string) ($row[$balCol] ?? '')) !== '')
                ? $this->parseCurrencyMinor((string) $row[$balCol])
                : null;

            $direction = null;
            $amountMinor = 0;

            if ($drCol !== null || $crCol !== null) {
                $drVal = $drCol !== null ? trim((string) ($row[$drCol] ?? '')) : '';
                $crVal = $crCol !== null ? trim((string) ($row[$crCol] ?? '')) : '';
                $drMinor = $drVal !== '' ? abs($this->parseCurrencyMinor($drVal)) : 0;
                $crMinor = $crVal !== '' ? abs($this->parseCurrencyMinor($crVal)) : 0;

                if ($crMinor > 0 && $drMinor === 0) {
                    $direction = 'DEPOSIT';
                    $amountMinor = $crMinor;
                } elseif ($drMinor > 0) {
                    $direction = 'WITHDRAWAL';
                    $amountMinor = $drMinor;
                }
            } elseif ($amtCol !== null) {
                $rawAmt = trim((string) ($row[$amtCol] ?? ''));
                if ($rawAmt === '') {
                    continue;
                }
                $signedMinor = $this->parseCurrencyMinor($rawAmt);
                $indicator = $typeCol !== null ? strtoupper(trim((string) ($row[$typeCol] ?? ''))) : '';
                if (in_array($indicator, ['CR', 'CREDIT', 'DEPOSIT', 'IN'], true)) {
                    $direction = 'DEPOSIT';
                } elseif (in_array($indicator, ['DR', 'DEBIT', 'WITHDRAWAL', 'OUT'], true)) {
                    $direction = 'WITHDRAWAL';
                } else {
                    $direction = $signedMinor >= 0 ? 'DEPOSIT' : 'WITHDRAWAL';
                }
                $amountMinor = abs($signedMinor);
            }

            if ($direction === null || $amountMinor <= 0) {
                continue;
            }

            $parsed[] = [
                'txn_date' => $txnDate,
                'value_date' => $txnDate,
                'reference_no' => $ref !== '' ? $ref : null,
                'narration' => $narration !== '' ? $narration : 'Bank Entry',
                'direction' => $direction,
                'amount_minor' => $amountMinor,
                'running_balance_minor' => $balMinor,
            ];
        }

        return $parsed;
    }

    /**
     * Parses SGML or XML OFX / QFX <STMTTRN> blocks.
     *
     * @return list<array<string, mixed>>
     */
    private function parseOfx(string $ofxContent): array
    {
        if (! preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/is', $ofxContent, $matches)) {
            throw new AccountingValidationException('No <STMTTRN> transactions found in OFX payload.');
        }

        $extractTag = static function (string $block, string $tag): ?string {
            if (preg_match('/<'.preg_quote($tag, '/').'>\s*([^<\r\n]+)/i', $block, $m)) {
                return trim($m[1]);
            }

            return null;
        };

        $parsed = [];
        foreach ($matches[1] as $block) {
            $dtRaw = $extractTag($block, 'DTPOSTED') ?? '';
            $amtRaw = $extractTag($block, 'TRNAMT') ?? '0';
            $trnType = strtoupper($extractTag($block, 'TRNTYPE') ?? '');
            $fitId = $extractTag($block, 'FITID');
            $chkNum = $extractTag($block, 'CHECKNUM');
            $name = $extractTag($block, 'NAME') ?? '';
            $memo = $extractTag($block, 'MEMO') ?? '';

            $ymd = substr(preg_replace('/\D/', '', $dtRaw) ?: '', 0, 8);
            $txnDate = $this->parseStatementDate($ymd, 'Ymd');
            $signedMinor = $this->parseCurrencyMinor($amtRaw);
            if ($signedMinor === 0) {
                continue;
            }

            $direction = ($signedMinor > 0 || $trnType === 'CREDIT' || $trnType === 'DEP')
                ? ($signedMinor < 0 ? 'WITHDRAWAL' : 'DEPOSIT')
                : 'WITHDRAWAL';

            $parsed[] = [
                'txn_date' => $txnDate,
                'value_date' => $txnDate,
                'reference_no' => $chkNum ?: $fitId,
                'narration' => trim("{$name} {$memo}") ?: 'OFX Entry',
                'direction' => $direction,
                'amount_minor' => abs($signedMinor),
                'running_balance_minor' => null,
            ];
        }

        return $parsed;
    }

    private function parseStatementDate(string $raw, ?string $preferredFormat): string
    {
        $val = trim($raw);
        if (is_numeric($val) && (float) $val > 20000 && (float) $val < 90000) {
            // Excel serial date (days since 1899-12-30)
            $unix = (int) round(((float) $val - 25569) * 86400);

            return gmdate('Y-m-d', $unix);
        }

        $formats = array_values(array_unique(array_filter([
            $preferredFormat,
            'Y-m-d',
            'd/m/Y',
            'd-m-Y',
            'd M Y',
            'd-M-Y',
            'Ymd',
            'm/d/Y',
        ])));

        foreach ($formats as $fmt) {
            $dt = DateTimeImmutable::createFromFormat('!'.$fmt, $val);
            if ($dt !== false) {
                return $dt->format('Y-m-d');
            }
        }

        $ts = strtotime($val);
        if ($ts === false) {
            throw new AccountingValidationException("Unparseable bank statement date: {$raw}");
        }

        return date('Y-m-d', $ts);
    }

    private function parseCurrencyMinor(string $raw): int
    {
        $clean = str_replace([',', '₹', '$', '€', '£', 'INR', ' ', "\u{00A0}"], '', trim($raw));
        if (preg_match('/^\((.+)\)$/', $clean, $m)) {
            $clean = '-'.$m[1];
        }

        return Money::toMinor($clean);
    }

    private function excelColToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = $index * 26 + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function allocateBankLedgerCode(int $companyId): string
    {
        $max = 1002;
        $codes = Account::query()->where('company_id', $companyId)->pluck('code');
        foreach ($codes as $code) {
            if (ctype_digit((string) $code)) {
                $num = (int) $code;
                if ($num >= 1002 && $num < 1100 && $num > $max) {
                    $max = $num;
                }
            }
        }

        return (string) ($max + 1);
    }
}
