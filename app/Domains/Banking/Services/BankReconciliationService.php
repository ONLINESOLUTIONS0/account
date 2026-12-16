<?php

declare(strict_types=1);

namespace App\Domains\Banking\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\BankStatementBatch;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Governance\Services\AuditLogService;
use Illuminate\Support\Facades\DB;

/**
 * Automated Smart Bank Reconciliation (BRS), confidence scoring, manual matching,
 * direct voucher creation from bank feed lines, and Tally/CA BRS summary reports.
 */
final class BankReconciliationService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly BankAccountAndStatementService $banks,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * Auto-match UNMATCHED statement lines against unreconciled posted ledger entries.
     *
     * @return array{matched_count: int, remaining_unmatched: int, matches: list<array<string, mixed>>}
     */
    public function autoMatch(
        int $companyId,
        int $bankAccountId,
        int $dateWindowDays = 7,
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use ($companyId, $bankAccountId, $dateWindowDays, $actor): array {
            $bank = BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);

            $stmtLines = BankStatementLine::query()
                ->where('company_id', $companyId)
                ->where('bank_account_id', $bank->id)
                ->where('recon_status', 'UNMATCHED')
                ->orderBy('txn_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $candidates = $this->loadUnreconciledLedgerCandidates($companyId, $bank->account_id);
            $chequesByVoucher = ChequeInstrument::query()
                ->where('company_id', $companyId)
                ->where('bank_account_id', $bank->id)
                ->whereIn('status', ['ISSUED', 'DEPOSITED', 'CLEARED'])
                ->get()
                ->filter(fn ($c) => $c->clearing_voucher_id !== null || $c->initial_voucher_id !== null)
                ->keyBy(fn ($c) => (int) ($c->clearing_voucher_id ?? $c->initial_voucher_id));

            $upiByVoucher = UpiPaymentRequest::query()
                ->where('company_id', $companyId)
                ->where('bank_account_id', $bank->id)
                ->whereNotNull('receipt_voucher_id')
                ->get()
                ->keyBy('receipt_voucher_id');

            $usedLedgerIds = [];
            $matches = [];
            $touchedBatchIds = [];

            foreach ($stmtLines as $line) {
                $expectedBookSide = $line->direction === 'DEPOSIT' ? 'DR' : 'CR';
                $lineTs = strtotime($line->txn_date->format('Y-m-d'));
                $lineNormRef = $this->normalizeRef($line->reference_no);

                $scored = [];
                foreach ($candidates as $cand) {
                    $leId = (int) $cand->ledger_entry_id;
                    if (isset($usedLedgerIds[$leId])) {
                        continue;
                    }
                    if ($cand->entry_type !== $expectedBookSide) {
                        continue;
                    }
                    $bookAmount = (int) $cand->base_amount_minor;
                    if ($bookAmount !== (int) $line->amount_minor) {
                        continue;
                    }

                    $bookTs = strtotime((string) $cand->voucher_date);
                    $daysDiff = (int) abs(($lineTs - $bookTs) / 86400);
                    if ($daysDiff > $dateWindowDays) {
                        continue;
                    }

                    $score = 50;
                    $rule = 'AMOUNT_WINDOW';

                    $cheque = $chequesByVoucher->get((int) $cand->voucher_id);
                    $upi = $upiByVoucher->get((int) $cand->voucher_id);

                    $candidateRefs = array_filter([
                        $this->normalizeRef($cand->reference_no),
                        $this->normalizeRef($cand->voucher_no),
                        $cheque ? $this->normalizeRef($cheque->cheque_no) : null,
                        $upi ? $this->normalizeRef($upi->utr_no) : null,
                        $upi ? $this->normalizeRef($upi->txn_ref) : null,
                    ]);

                    $refMatched = false;
                    foreach ($candidateRefs as $cRef) {
                        if ($lineNormRef !== '' && ($lineNormRef === $cRef || str_contains($lineNormRef, $cRef) || str_contains($cRef, $lineNormRef))) {
                            $refMatched = true;
                            break;
                        }
                        if ($cRef !== '' && strlen($cRef) >= 4 && str_contains(strtoupper($line->narration), strtoupper($cRef))) {
                            $refMatched = true;
                            break;
                        }
                    }

                    if ($refMatched) {
                        $score += 40;
                        $rule = $cheque ? 'AMOUNT_AND_CHEQUE_REF' : 'AMOUNT_AND_REF';
                    }

                    if ($daysDiff === 0) {
                        $score += 10;
                    } elseif ($daysDiff <= 2) {
                        $score += 6;
                    } elseif ($daysDiff <= 5) {
                        $score += 3;
                    }

                    if ($this->hasTokenOverlap((string) $cand->narration.' '.(string) $cand->line_narration, $line->narration)) {
                        $score += 5;
                    }

                    $scored[] = [
                        'candidate' => $cand,
                        'cheque' => $cheque,
                        'score' => min(100, $score),
                        'rule' => $rule,
                    ];
                }

                if ($scored === []) {
                    continue;
                }

                usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);
                $best = $scored[0];

                $isUnambiguous = count($scored) === 1
                    || $best['score'] >= 90
                    || ($best['score'] - $scored[1]['score']) >= 10;

                if (! $isUnambiguous || $best['score'] < 60) {
                    continue;
                }

                $cand = $best['candidate'];
                $usedLedgerIds[(int) $cand->ledger_entry_id] = true;

                $line->recon_status = 'AUTO_MATCHED';
                $line->matched_voucher_id = (int) $cand->voucher_id;
                $line->matched_ledger_entry_id = (int) $cand->ledger_entry_id;
                $line->matched_cheque_id = $best['cheque']?->id;
                $line->match_confidence = $best['score'];
                $line->match_rule = $best['rule'];
                $line->reconciled_at = now();
                $line->reconciled_by = $actor;
                $line->save();

                if ($best['cheque'] && in_array($best['cheque']->status, ['ISSUED', 'DEPOSITED'], true)) {
                    $best['cheque']->status = 'CLEARED';
                    $best['cheque']->cleared_date = $line->txn_date->format('Y-m-d');
                    $best['cheque']->save();
                }

                $touchedBatchIds[$line->batch_id] = true;
                $matches[] = [
                    'bank_statement_line_id' => $line->id,
                    'voucher_id' => (int) $cand->voucher_id,
                    'voucher_no' => $cand->voucher_no,
                    'ledger_entry_id' => (int) $cand->ledger_entry_id,
                    'amount_minor' => $line->amount_minor,
                    'confidence' => $best['score'],
                    'rule' => $best['rule'],
                ];
            }

            $this->refreshBatchMatchCounts(array_keys($touchedBatchIds));

            if ($matches !== []) {
                $this->auditLog->append($companyId, 'BRS_AUTO_MATCH', $bank->id, 'RECONCILE', $actor, after: [
                    'matched_count' => count($matches),
                ]);
            }

            $remaining = BankStatementLine::query()
                ->where('bank_account_id', $bank->id)
                ->where('recon_status', 'UNMATCHED')
                ->count();

            return [
                'matched_count' => count($matches),
                'remaining_unmatched' => $remaining,
                'matches' => $matches,
            ];
        });
    }

    public function manualMatch(
        int $companyId,
        int $bankStatementLineId,
        int $ledgerEntryId,
        string $actor = 'system',
    ): BankStatementLine {
        return DB::transaction(function () use ($companyId, $bankStatementLineId, $ledgerEntryId, $actor): BankStatementLine {
            $line = BankStatementLine::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($bankStatementLineId);

            if ($line->recon_status !== 'UNMATCHED') {
                throw new AccountingValidationException("Statement line #{$line->id} is already {$line->recon_status}.");
            }

            $bank = BankAccount::query()->where('company_id', $companyId)->findOrFail($line->bank_account_id);
            $le = DB::table('ledger_entries as le')
                ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
                ->where('le.company_id', $companyId)
                ->where('le.id', $ledgerEntryId)
                ->where('le.account_id', $bank->account_id)
                ->whereIn('v.status', ['POSTED', 'REVERSED'])
                ->where('v.is_non_posting', false)
                ->select('le.id', 'le.voucher_id', 'le.entry_type', 'le.base_amount_minor')
                ->first();

            if (! $le) {
                throw new AccountingValidationException("Posted ledger entry #{$ledgerEntryId} for bank ledger not found.");
            }

            $expectedSide = $line->direction === 'DEPOSIT' ? 'DR' : 'CR';
            if ($le->entry_type !== $expectedSide || (int) $le->base_amount_minor !== (int) $line->amount_minor) {
                throw new AccountingValidationException('Ledger entry side or amount does not match bank statement line.');
            }

            $alreadyUsed = BankStatementLine::query()
                ->where('matched_ledger_entry_id', $ledgerEntryId)
                ->exists();
            if ($alreadyUsed) {
                throw new AccountingValidationException("Ledger entry #{$ledgerEntryId} is already reconciled.");
            }

            $line->recon_status = 'MANUAL_MATCHED';
            $line->matched_voucher_id = (int) $le->voucher_id;
            $line->matched_ledger_entry_id = (int) $le->id;
            $line->match_confidence = 100;
            $line->match_rule = 'MANUAL';
            $line->reconciled_at = now();
            $line->reconciled_by = $actor;
            $line->save();

            $this->refreshBatchMatchCounts([$line->batch_id]);

            return $line->fresh();
        });
    }

    public function unmatch(int $companyId, int $bankStatementLineId, string $actor = 'system'): BankStatementLine
    {
        return DB::transaction(function () use ($companyId, $bankStatementLineId, $actor): BankStatementLine {
            $line = BankStatementLine::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($bankStatementLineId);

            $line->recon_status = 'UNMATCHED';
            $line->matched_voucher_id = null;
            $line->matched_ledger_entry_id = null;
            $line->matched_cheque_id = null;
            $line->match_confidence = 0;
            $line->match_rule = null;
            $line->reconciled_at = null;
            $line->reconciled_by = $actor;
            $line->save();

            $this->refreshBatchMatchCounts([$line->batch_id]);

            return $line->fresh();
        });
    }

    /**
     * Create a missing PAYMENT, RECEIPT, or CONTRA voucher directly from an unmatched bank feed line (e.g. bank charges, interest).
     */
    public function createVoucherAndReconcile(
        int $companyId,
        int $bankAccountId,
        int $branchId,
        int $financialYearId,
        int $bankStatementLineId,
        int $counterAccountId,
        ?int $costCentreId = null,
        ?string $narration = null,
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use (
            $companyId, $bankAccountId, $branchId, $financialYearId,
            $bankStatementLineId, $counterAccountId, $costCentreId, $narration, $actor
        ): array {
            $line = BankStatementLine::query()
                ->where('company_id', $companyId)
                ->where('bank_account_id', $bankAccountId)
                ->lockForUpdate()
                ->findOrFail($bankStatementLineId);

            if ($line->recon_status !== 'UNMATCHED') {
                throw new AccountingValidationException("Statement line #{$line->id} is already {$line->recon_status}.");
            }

            $bank = BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);
            $counter = Account::query()->with('group')->where('company_id', $companyId)->findOrFail($counterAccountId);

            $isContra = in_array($counter->group->code, ['CASH', 'BANK', 'BANK_OD'], true);
            $vType = $isContra ? 'CONTRA' : ($line->direction === 'DEPOSIT' ? 'RECEIPT' : 'PAYMENT');
            $desc = trim($narration ?? $line->narration);

            $vLines = $line->direction === 'DEPOSIT'
                ? [
                    new VoucherLineData($bank->account_id, 'DR', $line->amount_minor, $costCentreId, lineNarration: $desc),
                    new VoucherLineData($counter->id, 'CR', $line->amount_minor, $costCentreId, lineNarration: $desc),
                ]
                : [
                    new VoucherLineData($counter->id, 'DR', $line->amount_minor, $costCentreId, lineNarration: $desc),
                    new VoucherLineData($bank->account_id, 'CR', $line->amount_minor, $costCentreId, lineNarration: $desc),
                ];

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: $vType,
                voucherDate: $line->txn_date->format('Y-m-d'),
                lines: $vLines,
                narration: $desc,
                referenceNo: $line->reference_no,
                postImmediately: true,
                actor: $actor,
            );

            $bankEntry = $voucher->entries->firstWhere('account_id', $bank->account_id);

            $line->recon_status = 'VOUCHER_CREATED';
            $line->matched_voucher_id = $voucher->id;
            $line->matched_ledger_entry_id = $bankEntry?->id;
            $line->match_confidence = 100;
            $line->match_rule = 'CREATED_FROM_FEED';
            $line->reconciled_at = now();
            $line->reconciled_by = $actor;
            $line->save();

            $this->refreshBatchMatchCounts([$line->batch_id]);

            return ['statement_line' => $line->fresh(), 'voucher' => $voucher];
        });
    }

    /**
     * Classic Tally / Chartered Accountant Bank Reconciliation Statement (BRS).
     */
    public function getBrsReport(int $companyId, int $bankAccountId, ?string $asOfDate = null): array
    {
        $asOf = $asOfDate ?? date('Y-m-d');
        $bank = BankAccount::query()->where('company_id', $companyId)->with('account')->findOrFail($bankAccountId);

        $bookBalance = $this->banks->computeBookBalanceMinor($companyId, $bank->account);
        $unreconciledBook = $this->loadUnreconciledLedgerCandidates($companyId, $bank->account_id, $asOf);

        $unpresentedPayments = [];
        $unpresentedPaymentsMinor = 0;
        $unclearedDeposits = [];
        $unclearedDepositsMinor = 0;

        foreach ($unreconciledBook as $entry) {
            $amt = (int) $entry->base_amount_minor;
            $row = [
                'ledger_entry_id' => (int) $entry->ledger_entry_id,
                'voucher_id' => (int) $entry->voucher_id,
                'voucher_no' => $entry->voucher_no,
                'voucher_date' => $entry->voucher_date,
                'reference_no' => $entry->reference_no,
                'narration' => $entry->narration,
                'amount_minor' => $amt,
            ];
            if ($entry->entry_type === 'CR') {
                $unpresentedPaymentsMinor += $amt;
                $unpresentedPayments[] = $row;
            } else {
                $unclearedDepositsMinor += $amt;
                $unclearedDeposits[] = $row;
            }
        }

        $unmatchedBankLines = BankStatementLine::query()
            ->where('bank_account_id', $bank->id)
            ->where('recon_status', 'UNMATCHED')
            ->where('txn_date', '<=', $asOf)
            ->orderBy('txn_date')
            ->get();

        $bankCreditsNotInBooks = 0;
        $bankDebitsNotInBooks = 0;
        foreach ($unmatchedBankLines as $bLine) {
            if ($bLine->direction === 'DEPOSIT') {
                $bankCreditsNotInBooks += $bLine->amount_minor;
            } else {
                $bankDebitsNotInBooks += $bLine->amount_minor;
            }
        }

        $latestStmt = BankStatementLine::query()
            ->where('bank_account_id', $bank->id)
            ->where('txn_date', '<=', $asOf)
            ->whereNotNull('running_balance_minor')
            ->orderByDesc('txn_date')
            ->orderByDesc('id')
            ->first();

        // Standard BRS: Book + Cheques Issued Not Presented - Cheques Deposited Not Cleared + Unbooked Bank Credits - Unbooked Bank Debits
        $computedBankBalance = $bookBalance
            + $unpresentedPaymentsMinor
            - $unclearedDepositsMinor
            + $bankCreditsNotInBooks
            - $bankDebitsNotInBooks;

        $reportedStmtBalance = $latestStmt?->running_balance_minor;

        return [
            'as_of_date' => $asOf,
            'bank_account_id' => $bank->id,
            'bank_name' => $bank->bank_name,
            'account_number' => $bank->account_number,
            'balance_as_per_books_minor' => $bookBalance,
            'add_unpresented_payments_minor' => $unpresentedPaymentsMinor,
            'less_uncleared_deposits_minor' => $unclearedDepositsMinor,
            'add_unbooked_bank_credits_minor' => $bankCreditsNotInBooks,
            'less_unbooked_bank_debits_minor' => $bankDebitsNotInBooks,
            'computed_bank_balance_minor' => $computedBankBalance,
            'latest_statement_balance_minor' => $reportedStmtBalance,
            'reconciliation_difference_minor' => $reportedStmtBalance !== null ? ($computedBankBalance - $reportedStmtBalance) : 0,
            'unpresented_payments' => $unpresentedPayments,
            'uncleared_deposits' => $unclearedDeposits,
            'unmatched_bank_lines' => $unmatchedBankLines->values()->all(),
        ];
    }

    /**
     * @return list<object>
     */
    private function loadUnreconciledLedgerCandidates(int $companyId, int $accountId, ?string $asOfDate = null): array
    {
        $query = DB::table('ledger_entries as le')
            ->join('vouchers as v', 'v.id', '=', 'le.voucher_id')
            ->leftJoin('bank_statement_lines as bsl', 'bsl.matched_ledger_entry_id', '=', 'le.id')
            ->where('le.company_id', $companyId)
            ->where('le.account_id', $accountId)
            ->whereIn('v.status', ['POSTED', 'REVERSED'])
            ->where('v.is_non_posting', false)
            ->whereNull('bsl.id');

        if ($asOfDate !== null) {
            $query->where('v.voucher_date', '<=', $asOfDate);
        }

        return $query->select([
            'le.id as ledger_entry_id',
            'le.voucher_id',
            'le.entry_type',
            'le.amount_minor',
            'le.base_amount_minor',
            'le.line_narration',
            'v.voucher_no',
            'v.voucher_date',
            'v.reference_no',
            'v.narration',
        ])
            ->orderBy('v.voucher_date')
            ->orderBy('le.id')
            ->get()
            ->all();
    }

    /**
     * @param list<int> $batchIds
     */
    private function refreshBatchMatchCounts(array $batchIds): void
    {
        foreach (array_unique($batchIds) as $batchId) {
            $count = BankStatementLine::query()
                ->where('batch_id', $batchId)
                ->whereIn('recon_status', ['AUTO_MATCHED', 'MANUAL_MATCHED', 'VOUCHER_CREATED'])
                ->count();
            BankStatementBatch::query()->where('id', $batchId)->update(['matched_lines' => $count]);
        }
    }

    private function normalizeRef(?string $ref): string
    {
        if ($ref === null) {
            return '';
        }
        $clean = strtoupper(preg_replace('/[^A-Z0-9]/i', '', trim($ref)) ?: '');
        if ($clean !== '' && ctype_digit($clean)) {
            return ltrim($clean, '0') ?: '0';
        }

        return $clean;
    }

    private function hasTokenOverlap(string $a, string $b): bool
    {
        $wordsA = array_filter(preg_split('/[^A-Z0-9]+/i', strtoupper($a)) ?: [], fn ($w) => strlen($w) >= 4);
        $wordsB = array_filter(preg_split('/[^A-Z0-9]+/i', strtoupper($b)) ?: [], fn ($w) => strlen($w) >= 4);

        return array_intersect($wordsA, $wordsB) !== [];
    }
}
