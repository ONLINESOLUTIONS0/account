<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Exceptions\DuplicateIdempotencyException;
use App\Domains\Accounting\Exceptions\ImmutabilityViolationException;
use App\Domains\Accounting\Exceptions\PeriodLockedException;
use App\Domains\Accounting\Exceptions\UnbalancedVoucherException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Models\AccountOpeningBalance;
use App\Domains\Accounting\Models\Budget;
use App\Domains\Accounting\Models\BudgetLine;
use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Accounting\Models\LedgerEntry;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Accounting\Models\VoucherSeries;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\FinancialYear;
use App\Support\Money;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Immutable double-entry General Ledger, Chart of Accounts, Cost Centres, Budgets, and Vouchers.
 */
final class LedgerService
{
    public const VALID_VOUCHER_TYPES = [
        'CONTRA',
        'PAYMENT',
        'RECEIPT',
        'JOURNAL',
        'SALES',
        'PURCHASE',
        'CREDIT_NOTE',
        'DEBIT_NOTE',
        'MEMO',
        'STOCK_JOURNAL',
        'MANUFACTURING',
    ];

    public function __construct(
        private readonly AuditLogService $auditLog,
    ) {}

    public function createAccountGroup(
        int $companyId,
        string $code,
        string $name,
        int $parentGroupId,
        ?bool $affectsGrossProfit = null,
        int $displayOrder = 100,
        string $actor = 'system',
    ): AccountGroup {
        $cleanCode = strtoupper(trim($code));
        $cleanName = trim($name);
        if ($cleanCode === '' || $cleanName === '') {
            throw new AccountingValidationException('Account group code and name are required.');
        }

        return DB::transaction(function () use ($companyId, $cleanCode, $cleanName, $parentGroupId, $affectsGrossProfit, $displayOrder, $actor): AccountGroup {
            $parent = AccountGroup::query()
                ->where('company_id', $companyId)
                ->findOrFail($parentGroupId);

            $group = AccountGroup::query()->create([
                'company_id' => $companyId,
                'code' => $cleanCode,
                'name' => $cleanName,
                'root_type' => $parent->root_type,
                'nature' => $parent->nature,
                'parent_group_id' => $parent->id,
                'affects_gross_profit' => $affectsGrossProfit ?? $parent->affects_gross_profit,
                'display_order' => $displayOrder,
                'is_system' => false,
            ]);

            $this->auditLog->append($companyId, 'ACCOUNT_GROUP', $group->id, 'CREATE', $actor, after: $group->toArray());

            return $group;
        });
    }

    public function createAccount(
        int $companyId,
        int $groupId,
        string $code,
        string $name,
        ?string $normalBalance = null,
        string $accountSubtype = 'GENERAL',
        int $openingBalanceMinor = 0,
        ?string $openingBalanceType = null,
        ?string $currency = null,
        ?int $financialYearId = null,
        string $actor = 'system',
    ): Account {
        $cleanCode = strtoupper(trim($code));
        $cleanName = trim($name);
        if ($cleanCode === '' || $cleanName === '') {
            throw new AccountingValidationException('Account code and name are required.');
        }
        if ($openingBalanceMinor < 0) {
            throw new AccountingValidationException('opening_balance_minor must be >= 0.');
        }

        return DB::transaction(function () use (
            $companyId, $groupId, $cleanCode, $cleanName, $normalBalance,
            $accountSubtype, $openingBalanceMinor, $openingBalanceType, $currency, $financialYearId, $actor
        ): Account {
            $company = Company::query()->findOrFail($companyId);
            $group = AccountGroup::query()->where('company_id', $companyId)->findOrFail($groupId);

            $defaultNormal = in_array($group->root_type, ['ASSET', 'EXPENSE'], true) ? 'DR' : 'CR';
            $resolvedNormal = strtoupper($normalBalance ?? $defaultNormal);
            $resolvedOpenType = strtoupper($openingBalanceType ?? $resolvedNormal);
            if (! in_array($resolvedNormal, ['DR', 'CR'], true) || ! in_array($resolvedOpenType, ['DR', 'CR'], true)) {
                throw new AccountingValidationException("normal_balance and opening_balance_type must be 'DR' or 'CR'.");
            }

            $account = Account::query()->create([
                'company_id' => $companyId,
                'group_id' => $group->id,
                'code' => $cleanCode,
                'name' => $cleanName,
                'normal_balance' => $resolvedNormal,
                'account_subtype' => strtoupper(trim($accountSubtype)),
                'opening_balance_minor' => $openingBalanceMinor,
                'opening_balance_type' => $resolvedOpenType,
                'currency' => strtoupper(trim($currency ?? $company->base_currency)),
                'is_system' => false,
                'is_active' => true,
            ]);

            if ($financialYearId !== null) {
                FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
                AccountOpeningBalance::query()->updateOrCreate(
                    ['financial_year_id' => $financialYearId, 'account_id' => $account->id],
                    [
                        'company_id' => $companyId,
                        'opening_balance_minor' => $openingBalanceMinor,
                        'opening_balance_type' => $resolvedOpenType,
                    ]
                );
            }

            $this->auditLog->append($companyId, 'ACCOUNT', $account->id, 'CREATE', $actor, after: $account->toArray());

            return $account;
        });
    }

    public function setAccountOpeningBalance(
        int $companyId,
        int $financialYearId,
        int $accountId,
        int $openingBalanceMinor,
        string $openingBalanceType,
        string $actor = 'system',
    ): AccountOpeningBalance {
        if ($openingBalanceMinor < 0) {
            throw new AccountingValidationException('opening_balance_minor must be >= 0.');
        }
        $side = strtoupper(trim($openingBalanceType));
        if (! in_array($side, ['DR', 'CR'], true)) {
            throw new AccountingValidationException("opening_balance_type must be 'DR' or 'CR'.");
        }

        return DB::transaction(function () use ($companyId, $financialYearId, $accountId, $openingBalanceMinor, $side, $actor): AccountOpeningBalance {
            $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            if ($fy->is_closed) {
                throw new PeriodLockedException("Cannot change opening balance on closed FY {$fy->code}.");
            }
            $account = Account::query()->where('company_id', $companyId)->findOrFail($accountId);

            $existing = AccountOpeningBalance::query()
                ->where('financial_year_id', $financialYearId)
                ->where('account_id', $accountId)
                ->first();

            $before = $existing?->toArray();
            $record = AccountOpeningBalance::query()->updateOrCreate(
                ['financial_year_id' => $financialYearId, 'account_id' => $accountId],
                [
                    'company_id' => $companyId,
                    'opening_balance_minor' => $openingBalanceMinor,
                    'opening_balance_type' => $side,
                ]
            );

            // Sync account-level fallback if this is the company's first/only active FY.
            $fyCount = FinancialYear::query()->where('company_id', $companyId)->count();
            if ($fyCount === 1) {
                $account->opening_balance_minor = $openingBalanceMinor;
                $account->opening_balance_type = $side;
                $account->save();
            }

            $this->auditLog->append(
                $companyId,
                'ACCOUNT_OPENING_BALANCE',
                "{$financialYearId}:{$accountId}",
                'SET_OPENING',
                $actor,
                $before,
                $record->toArray(),
            );

            return $record;
        });
    }

    public function createCostCentre(
        int $companyId,
        string $code,
        string $name,
        string $category = 'PRIMARY',
        ?int $branchId = null,
        ?int $parentId = null,
        string $actor = 'system',
    ): CostCentre {
        $cleanCode = strtoupper(trim($code));
        $cleanName = trim($name);
        if ($cleanCode === '' || $cleanName === '') {
            throw new AccountingValidationException('Cost centre code and name are required.');
        }

        return DB::transaction(function () use ($companyId, $cleanCode, $cleanName, $category, $branchId, $parentId, $actor): CostCentre {
            Company::query()->findOrFail($companyId);
            if ($branchId !== null) {
                Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
            }

            $cc = CostCentre::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'code' => $cleanCode,
                'name' => $cleanName,
                'category' => strtoupper(trim($category)),
                'parent_id' => $parentId,
                'is_active' => true,
            ]);

            $this->auditLog->append($companyId, 'COST_CENTRE', $cc->id, 'CREATE', $actor, after: $cc->toArray());

            return $cc;
        });
    }

    /**
     * @param list<array{account_id:int, cost_centre_id?:int|null, period_start:string, period_end:string, amount_minor:int}> $lines
     */
    public function createBudget(
        int $companyId,
        int $financialYearId,
        string $code,
        string $name,
        string $periodType = 'ANNUAL',
        array $lines = [],
        string $actor = 'system',
    ): Budget {
        return DB::transaction(function () use ($companyId, $financialYearId, $code, $name, $periodType, $lines, $actor): Budget {
            FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            $budget = Budget::query()->create([
                'company_id' => $companyId,
                'financial_year_id' => $financialYearId,
                'code' => strtoupper(trim($code)),
                'name' => trim($name),
                'period_type' => strtoupper(trim($periodType)),
                'is_active' => true,
            ]);

            foreach ($lines as $line) {
                Account::query()->where('company_id', $companyId)->findOrFail($line['account_id']);
                BudgetLine::query()->create([
                    'budget_id' => $budget->id,
                    'account_id' => $line['account_id'],
                    'cost_centre_id' => $line['cost_centre_id'] ?? null,
                    'period_start' => $this->assertIsoDate($line['period_start'], 'period_start'),
                    'period_end' => $this->assertIsoDate($line['period_end'], 'period_end'),
                    'amount_minor' => $line['amount_minor'],
                ]);
            }

            $this->auditLog->append($companyId, 'BUDGET', $budget->id, 'CREATE', $actor, after: $budget->load('lines')->toArray());

            return $budget->load('lines');
        });
    }

    /**
     * @param list<VoucherLineData> $lines
     */
    public function createVoucher(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $voucherType,
        string $voucherDate,
        array $lines,
        string $narration = '',
        ?string $referenceNo = null,
        ?string $voucherNo = null,
        bool $postImmediately = true,
        bool $submitForApproval = false,
        ?string $idempotencyKey = null,
        string $actor = 'system',
    ): Voucher {
        $vtype = strtoupper(trim($voucherType));
        if (! in_array($vtype, self::VALID_VOUCHER_TYPES, true)) {
            throw new AccountingValidationException("Unsupported voucher_type: {$voucherType}");
        }
        if ($postImmediately && $submitForApproval) {
            throw new AccountingValidationException('Cannot set both postImmediately and submitForApproval.');
        }

        $vdate = $this->assertIsoDate($voucherDate, 'voucher_date');
        $isNonPosting = $vtype === 'MEMO';

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $vtype, $vdate, $lines,
            $narration, $referenceNo, $voucherNo, $postImmediately, $submitForApproval,
            $idempotencyKey, $isNonPosting, $actor
        ): Voucher {
            $company = Company::query()->findOrFail($companyId);
            Branch::query()->where('company_id', $companyId)->where('is_active', true)->findOrFail($branchId);
            $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            $this->assertPostingDateAllowed($fy, $vdate);

            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $existing = Voucher::query()
                    ->where('company_id', $companyId)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing) {
                    throw new DuplicateIdempotencyException(
                        "Idempotency key '{$idempotencyKey}' already used by voucher_id={$existing->id}."
                    );
                }
            }

            $preparedLines = $this->validateAndPrepareLines(
                companyId: $companyId,
                baseCurrency: $company->base_currency,
                voucherType: $vtype,
                lines: $lines,
                requireBalance: ($postImmediately || $submitForApproval) && ! $isNonPosting,
            );

            $resolvedNo = $voucherNo !== null && trim($voucherNo) !== ''
                ? trim($voucherNo)
                : $this->allocateVoucherNo($companyId, $branchId, $financialYearId, $vtype);

            // Phase 1: Insert DRAFT voucher header + ledger entries inside InnoDB transaction.
            $voucher = Voucher::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'voucher_type' => $vtype,
                'voucher_no' => $resolvedNo,
                'voucher_date' => $vdate,
                'reference_no' => $referenceNo !== null ? trim($referenceNo) : null,
                'narration' => trim($narration),
                'status' => 'DRAFT',
                'is_non_posting' => $isNonPosting,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $actor,
                'version' => 1,
            ]);

            foreach ($preparedLines as $idx => $line) {
                LedgerEntry::query()->create([
                    'voucher_id' => $voucher->id,
                    'company_id' => $companyId,
                    'branch_id' => $branchId,
                    'line_no' => $idx + 1,
                    'account_id' => $line['account_id'],
                    'cost_centre_id' => $line['cost_centre_id'],
                    'entry_type' => $line['entry_type'],
                    'amount_minor' => $line['amount_minor'],
                    'currency' => $line['currency'],
                    'exchange_rate' => $line['exchange_rate'],
                    'base_amount_minor' => $line['base_amount_minor'],
                    'line_narration' => $line['line_narration'],
                ]);
            }

            // Phase 2: Transition to PENDING_APPROVAL or POSTED (MySQL BEFORE UPDATE trigger verifies sum).
            $action = 'CREATE_DRAFT';
            if ($submitForApproval) {
                $voucher->status = 'PENDING_APPROVAL';
                $voucher->save();
                $action = 'SUBMIT';
            } elseif ($postImmediately) {
                $voucher->status = 'POSTED';
                $voucher->approved_by = $actor;
                $voucher->posted_at = now();
                $voucher->save();
                $action = 'POST';
            }

            $fresh = $voucher->fresh(['entries.account']);
            $this->auditLog->append($companyId, 'VOUCHER', $fresh->id, $action, $actor, after: $fresh->toArray());

            return $fresh;
        });
    }

    public function approveAndPostVoucher(int $companyId, int $voucherId, string $actor): Voucher
    {
        return DB::transaction(function () use ($companyId, $voucherId, $actor): Voucher {
            $voucher = Voucher::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->with('entries.account')
                ->findOrFail($voucherId);

            if (! in_array($voucher->status, ['DRAFT', 'PENDING_APPROVAL'], true)) {
                throw new ImmutabilityViolationException(
                    "Only DRAFT or PENDING_APPROVAL vouchers can be posted (got {$voucher->status})."
                );
            }

            $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($voucher->financial_year_id);
            $this->assertPostingDateAllowed($fy, $voucher->voucher_date->format('Y-m-d'));

            if (! $voucher->is_non_posting) {
                $this->assertStoredLinesBalanced($voucher->id);
            }

            $before = $voucher->toArray();
            $voucher->status = 'POSTED';
            $voucher->approved_by = $actor;
            $voucher->posted_at = now();
            $voucher->save();

            $fresh = $voucher->fresh(['entries.account']);
            $this->auditLog->append($companyId, 'VOUCHER', $fresh->id, 'APPROVE_AND_POST', $actor, $before, $fresh->toArray());

            return $fresh;
        });
    }

    public function cancelDraftVoucher(int $companyId, int $voucherId, string $actor, string $reason = ''): Voucher
    {
        return DB::transaction(function () use ($companyId, $voucherId, $actor, $reason): Voucher {
            $voucher = Voucher::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->with('entries.account')
                ->findOrFail($voucherId);

            if (! in_array($voucher->status, ['DRAFT', 'PENDING_APPROVAL'], true)) {
                throw new ImmutabilityViolationException('Posted vouchers cannot be cancelled; use reverseVoucher instead.');
            }

            $before = $voucher->toArray();
            $voucher->status = 'CANCELLED';
            if (trim($reason) !== '') {
                $voucher->narration = trim($voucher->narration.' [CANCELLED: '.trim($reason).']');
            }
            $voucher->save();

            $fresh = $voucher->fresh(['entries.account']);
            $this->auditLog->append($companyId, 'VOUCHER', $fresh->id, 'CANCEL_DRAFT', $actor, $before, $fresh->toArray());

            return $fresh;
        });
    }

    /**
     * @return array{original_voucher: Voucher, reversal_voucher: Voucher}
     */
    public function reverseVoucher(
        int $companyId,
        int $voucherId,
        ?string $reversalDate = null,
        string $reason = 'Correction reversal',
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use ($companyId, $voucherId, $reversalDate, $reason, $actor): array {
            $orig = Voucher::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->with('entries.account')
                ->findOrFail($voucherId);

            if ($orig->status !== 'POSTED') {
                throw new ImmutabilityViolationException("Only POSTED vouchers can be reversed (current status={$orig->status}).");
            }

            $revDate = $this->assertIsoDate($reversalDate ?? $orig->voucher_date->format('Y-m-d'), 'reversal_date');
            $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($orig->financial_year_id);
            $this->assertPostingDateAllowed($fy, $revDate);

            $revNo = $this->allocateVoucherNo($companyId, $orig->branch_id, $orig->financial_year_id, $orig->voucher_type);

            $rev = Voucher::query()->create([
                'company_id' => $companyId,
                'branch_id' => $orig->branch_id,
                'financial_year_id' => $orig->financial_year_id,
                'voucher_type' => $orig->voucher_type,
                'voucher_no' => $revNo,
                'voucher_date' => $revDate,
                'reference_no' => $orig->voucher_no,
                'narration' => "Reversal of {$orig->voucher_no}: ".trim($reason),
                'status' => 'DRAFT',
                'is_non_posting' => $orig->is_non_posting,
                'reverses_voucher_id' => $orig->id,
                'created_by' => $actor,
                'version' => 1,
            ]);

            foreach ($orig->entries as $line) {
                LedgerEntry::query()->create([
                    'voucher_id' => $rev->id,
                    'company_id' => $companyId,
                    'branch_id' => $line->branch_id,
                    'line_no' => $line->line_no,
                    'account_id' => $line->account_id,
                    'cost_centre_id' => $line->cost_centre_id,
                    'entry_type' => $line->entry_type === 'DR' ? 'CR' : 'DR',
                    'amount_minor' => $line->amount_minor,
                    'currency' => $line->currency,
                    'exchange_rate' => $line->exchange_rate,
                    'base_amount_minor' => $line->base_amount_minor,
                    'line_narration' => trim('Reversal: '.$line->line_narration),
                ]);
            }

            $rev->status = 'POSTED';
            $rev->approved_by = $actor;
            $rev->posted_at = now();
            $rev->save();

            $beforeOrig = $orig->toArray();
            $orig->status = 'REVERSED';
            $orig->reversed_by_voucher_id = $rev->id;
            $orig->save();

            $freshOrig = $orig->fresh(['entries.account']);
            $freshRev = $rev->fresh(['entries.account']);

            $this->auditLog->append($companyId, 'VOUCHER', $freshOrig->id, 'REVERSE', $actor, $beforeOrig, $freshOrig->toArray());
            $this->auditLog->append($companyId, 'VOUCHER', $freshRev->id, 'POST_REVERSAL', $actor, after: $freshRev->toArray());

            return [
                'original_voucher' => $freshOrig,
                'reversal_voucher' => $freshRev,
            ];
        });
    }

    private function assertIsoDate(string $value, string $field): string
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($dt === false || $dt->format('Y-m-d') !== trim($value)) {
            throw new AccountingValidationException("Invalid {$field} (expected YYYY-MM-DD): {$value}");
        }

        return $dt->format('Y-m-d');
    }

    private function assertPostingDateAllowed(FinancialYear $fy, string $voucherDate): void
    {
        if ($fy->is_closed) {
            throw new PeriodLockedException("Financial year {$fy->code} is closed.");
        }
        $start = $fy->start_date->format('Y-m-d');
        $end = $fy->end_date->format('Y-m-d');
        if ($voucherDate < $start || $voucherDate > $end) {
            throw new PeriodLockedException("Date {$voucherDate} is outside financial year {$fy->code} ({$start}..{$end}).");
        }
        if ($fy->lock_date !== null && $voucherDate <= $fy->lock_date->format('Y-m-d')) {
            throw new PeriodLockedException("Date {$voucherDate} is locked on or before lock_date {$fy->lock_date->format('Y-m-d')}.");
        }
    }

    /**
     * @param list<VoucherLineData> $lines
     * @return list<array<string,mixed>>
     */
    private function validateAndPrepareLines(
        int $companyId,
        string $baseCurrency,
        string $voucherType,
        array $lines,
        bool $requireBalance,
    ): array {
        if ($requireBalance && count($lines) < 2) {
            throw new UnbalancedVoucherException('A posting voucher requires at least 2 ledger lines.');
        }
        if ($lines === []) {
            throw new AccountingValidationException('Voucher must include at least 1 ledger line.');
        }

        $prepared = [];
        $totalDr = 0;
        $totalCr = 0;

        foreach ($lines as $idx => $line) {
            $lineNo = $idx + 1;
            $side = strtoupper(trim($line->entryType));
            if (! in_array($side, ['DR', 'CR'], true)) {
                throw new AccountingValidationException("Line {$lineNo}: entryType must be 'DR' or 'CR'.");
            }
            if ($line->amountMinor <= 0) {
                throw new AccountingValidationException("Line {$lineNo}: amountMinor must be > 0.");
            }

            $account = Account::query()
                ->with('group')
                ->where('company_id', $companyId)
                ->find($line->accountId);
            if (! $account) {
                throw new AccountingValidationException("Line {$lineNo}: account {$line->accountId} not found in company {$companyId}.");
            }
            if (! $account->is_active) {
                throw new AccountingValidationException("Line {$lineNo}: account '{$account->name}' is inactive.");
            }
            if ($voucherType === 'CONTRA' && ! in_array($account->group->code, ['CASH', 'BANK', 'BANK_OD'], true)) {
                throw new AccountingValidationException(
                    "CONTRA voucher line {$lineNo} ({$account->name}) must use a Cash, Bank, or Bank OD account."
                );
            }

            if ($line->costCentreId !== null) {
                $ccOk = CostCentre::query()
                    ->where('company_id', $companyId)
                    ->where('is_active', true)
                    ->where('id', $line->costCentreId)
                    ->exists();
                if (! $ccOk) {
                    throw new AccountingValidationException("Line {$lineNo}: active cost centre {$line->costCentreId} not found.");
                }
            }

            $curr = strtoupper(trim($line->currency ?? $baseCurrency));
            $rate = $curr === $baseCurrency ? '1.000000' : Money::normalizeFxRate($line->exchangeRate);
            $baseMinor = ($curr === $baseCurrency && bccomp($rate, '1', 6) === 0)
                ? $line->amountMinor
                : Money::convertToBaseMinor($line->amountMinor, $rate);

            if ($side === 'DR') {
                $totalDr += $baseMinor;
            } else {
                $totalCr += $baseMinor;
            }

            $prepared[] = [
                'account_id' => $line->accountId,
                'cost_centre_id' => $line->costCentreId,
                'entry_type' => $side,
                'amount_minor' => $line->amountMinor,
                'currency' => $curr,
                'exchange_rate' => $rate,
                'base_amount_minor' => $baseMinor,
                'line_narration' => trim($line->lineNarration),
            ];
        }

        if ($requireBalance && ($totalDr <= 0 || $totalDr !== $totalCr)) {
            throw new UnbalancedVoucherException("Unbalanced voucher: total DR ({$totalDr}) != total CR ({$totalCr}).");
        }

        return $prepared;
    }

    private function assertStoredLinesBalanced(int $voucherId): void
    {
        $totals = DB::table('ledger_entries')
            ->where('voucher_id', $voucherId)
            ->selectRaw("
                COUNT(*) AS cnt,
                COALESCE(SUM(CASE WHEN entry_type = 'DR' THEN base_amount_minor ELSE 0 END), 0) AS dr_minor,
                COALESCE(SUM(CASE WHEN entry_type = 'CR' THEN base_amount_minor ELSE 0 END), 0) AS cr_minor
            ")
            ->first();

        if ((int) $totals->cnt < 2) {
            throw new UnbalancedVoucherException('Voucher requires at least 2 ledger lines before posting.');
        }
        if ((int) $totals->dr_minor <= 0 || (int) $totals->dr_minor !== (int) $totals->cr_minor) {
            throw new UnbalancedVoucherException(
                "Unbalanced stored voucher: DR={$totals->dr_minor} != CR={$totals->cr_minor}."
            );
        }
    }

    private function allocateVoucherNo(int $companyId, int $branchId, int $financialYearId, string $voucherType): string
    {
        $series = VoucherSeries::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->where('financial_year_id', $financialYearId)
            ->where('voucher_type', $voucherType)
            ->lockForUpdate()
            ->firstOrFail();

        $seq = $series->next_number;
        $series->next_number = $seq + 1;
        $series->save();

        return $series->prefix.str_pad((string) $seq, $series->padding, '0', STR_PAD_LEFT);
    }
}
