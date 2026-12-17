<?php

declare(strict_types=1);

namespace App\Domains\Organization\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Exceptions\PeriodLockedException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountOpeningBalance;
use App\Domains\Accounting\Services\ChartOfAccountsSeeder;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\CompanyUser;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Organization\Support\BusinessCategories;
use Illuminate\Support\Facades\DB;

/**
 * Manages companies, multi-branch/multi-GSTIN setups, financial years, period locks,
 * and year-end closing with balance & retained earnings roll-forward.
 */
final class OrganizationService
{
    public function __construct(
        private readonly ChartOfAccountsSeeder $coaSeeder,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * @return array{company: Company, branch: Branch, financial_year: FinancialYear, groups: array<string,int>, accounts: array<string,int>}
     */
    public function createCompany(
        string $code,
        string $name,
        ?string $legalName = null,
        string $baseCurrency = 'INR',
        int $currencyScale = 100,
        string $countryCode = 'IN',
        string $stateCode = '27',
        ?string $pan = null,
        string $gstScheme = 'REGULAR',
        string $hoBranchCode = 'HO',
        string $hoBranchName = 'Head Office',
        ?string $hoGstin = null,
        string $fyCode = '2026-27',
        string $fyStartDate = '2026-04-01',
        string $fyEndDate = '2027-03-31',
        string $actor = 'system',
        ?string $businessCategory = null,
    ): array {
        $cleanCode = strtoupper(trim($code));
        $cleanName = trim($name);
        if ($cleanCode === '' || $cleanName === '') {
            throw new AccountingValidationException('Company code and name are required.');
        }
        if ($fyStartDate >= $fyEndDate) {
            throw new AccountingValidationException('Financial year start_date must precede end_date.');
        }

        return DB::transaction(function () use (
            $cleanCode, $cleanName, $legalName, $baseCurrency, $currencyScale,
            $countryCode, $stateCode, $pan, $gstScheme, $hoBranchCode,
            $hoBranchName, $hoGstin, $fyCode, $fyStartDate, $fyEndDate, $actor, $businessCategory
        ): array {
            $company = Company::query()->create([
                'code' => $cleanCode,
                'name' => $cleanName,
                'legal_name' => trim($legalName ?? $cleanName),
                'base_currency' => strtoupper(trim($baseCurrency)),
                'currency_scale' => $currencyScale,
                'country_code' => strtoupper(trim($countryCode)),
                'state_code' => trim($stateCode),
                'pan' => $pan ? strtoupper(trim($pan)) : null,
                'gst_scheme' => $gstScheme,
                'business_category' => BusinessCategories::normalizeCategory($businessCategory),
                'pos_settings_json' => BusinessCategories::defaultPosSettings(),
                'is_active' => true,
            ]);

            $branch = Branch::query()->create([
                'company_id' => $company->id,
                'code' => strtoupper(trim($hoBranchCode)),
                'name' => trim($hoBranchName),
                'gstin' => $hoGstin ? strtoupper(trim($hoGstin)) : null,
                'state_code' => trim($stateCode),
                'is_head_office' => true,
                'is_active' => true,
            ]);

            $fy = FinancialYear::query()->create([
                'company_id' => $company->id,
                'code' => trim($fyCode),
                'start_date' => $fyStartDate,
                'end_date' => $fyEndDate,
                'is_closed' => false,
                'is_active' => true,
            ]);

            $seeded = $this->coaSeeder->seedCompany($company->id, $company->base_currency);
            $this->coaSeeder->seedVoucherSeries($company->id, $branch->id, $fy->id, $branch->code, $fy->code);

            $this->auditLog->append(
                companyId: $company->id,
                entityType: 'COMPANY',
                entityId: $company->id,
                action: 'CREATE',
                actor: $actor,
                after: [
                    'company' => $company->toArray(),
                    'branch_id' => $branch->id,
                    'financial_year_id' => $fy->id,
                ],
            );

            return [
                'company' => $company,
                'branch' => $branch,
                'financial_year' => $fy,
                'groups' => $seeded['groups'],
                'accounts' => $seeded['accounts'],
            ];
        });
    }

    public function createBranch(
        int $companyId,
        string $code,
        string $name,
        string $stateCode,
        ?string $gstin = null,
        ?string $address = null,
        string $actor = 'system',
    ): Branch {
        $cleanCode = strtoupper(trim($code));
        $cleanName = trim($name);
        if ($cleanCode === '' || $cleanName === '') {
            throw new AccountingValidationException('Branch code and name are required.');
        }

        return DB::transaction(function () use ($companyId, $cleanCode, $cleanName, $stateCode, $gstin, $address, $actor): Branch {
            Company::query()->findOrFail($companyId);

            $branch = Branch::query()->create([
                'company_id' => $companyId,
                'code' => $cleanCode,
                'name' => $cleanName,
                'gstin' => $gstin ? strtoupper(trim($gstin)) : null,
                'state_code' => trim($stateCode),
                'address' => $address ? trim($address) : null,
                'is_head_office' => false,
                'is_active' => true,
            ]);

            $fys = FinancialYear::query()->where('company_id', $companyId)->get();
            foreach ($fys as $fy) {
                $this->coaSeeder->seedVoucherSeries($companyId, $branch->id, $fy->id, $branch->code, $fy->code);
            }

            $this->auditLog->append($companyId, 'BRANCH', $branch->id, 'CREATE', $actor, after: $branch->toArray());

            return $branch;
        });
    }

    public function setPeriodLock(
        int $companyId,
        int $financialYearId,
        ?string $lockDate,
        ?bool $isClosed = null,
        string $actor = 'system',
    ): FinancialYear {
        return DB::transaction(function () use ($companyId, $financialYearId, $lockDate, $isClosed, $actor): FinancialYear {
            $fy = FinancialYear::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($financialYearId);

            $before = $fy->toArray();
            $startStr = $fy->start_date->format('Y-m-d');
            $endStr = $fy->end_date->format('Y-m-d');
            if ($lockDate !== null && ($lockDate < $startStr || $lockDate > $endStr)) {
                throw new AccountingValidationException('lock_date must fall within the financial year date range.');
            }

            $fy->lock_date = $lockDate;
            if ($isClosed !== null) {
                $fy->is_closed = $isClosed;
                $fy->closed_at = $isClosed ? now() : null;
                $fy->closed_by = $isClosed ? $actor : null;
            }
            $fy->save();

            $this->auditLog->append($companyId, 'FINANCIAL_YEAR', $fy->id, 'LOCK_UPDATE', $actor, $before, $fy->toArray());

            return $fy->fresh();
        });
    }

    /**
     * Execute year-end closing: freezes the closing FY, computes Net Profit/(Loss) transferred
     * to Retained Earnings (3002), rolls forward Balance Sheet closing balances as opening
     * balances for the new FY, and seeds voucher series for all branches.
     *
     * @return array{closed_fy: FinancialYear, next_fy: FinancialYear, net_profit_minor: int, rolled_accounts: int}
     */
    public function closeFinancialYearAndRollForward(
        int $companyId,
        int $closingFyId,
        string $nextFyCode,
        string $nextStartDate,
        string $nextEndDate,
        ?int $closingStockMinor = null,
        string $actor = 'system',
    ): array {
        if ($nextStartDate >= $nextEndDate) {
            throw new AccountingValidationException('Next FY start_date must precede end_date.');
        }

        return DB::transaction(function () use (
            $companyId, $closingFyId, $nextFyCode, $nextStartDate, $nextEndDate, $closingStockMinor, $actor
        ): array {
            $closingFy = FinancialYear::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($closingFyId);

            if ($closingFy->is_closed) {
                throw new PeriodLockedException("Financial year {$closingFy->code} is already closed.");
            }

            $reports = app(FinancialReportService::class);
            $tb = $reports->getTrialBalance($companyId, $closingFyId, includeZero: true);
            $pnl = $reports->getProfitAndLoss(
                companyId: $companyId,
                financialYearId: $closingFyId,
                closingStockMinor: $closingStockMinor,
            );
            $netProfitMinor = $pnl['net_profit_minor'];

            $retainedAcc = Account::query()
                ->where('company_id', $companyId)
                ->where('code', '3002')
                ->firstOrFail();

            $beforeFy = $closingFy->toArray();
            $closingFy->is_closed = true;
            $closingFy->lock_date = $closingFy->end_date->format('Y-m-d');
            $closingFy->closed_at = now();
            $closingFy->closed_by = $actor;
            $closingFy->save();

            $nextFy = FinancialYear::query()->create([
                'company_id' => $companyId,
                'code' => trim($nextFyCode),
                'start_date' => $nextStartDate,
                'end_date' => $nextEndDate,
                'is_closed' => false,
                'is_active' => true,
            ]);

            // Preserve historical opening balances per FY while rolling Balance Sheet & Retained Earnings forward.
            $rolledCount = 0;
            foreach ($tb['accounts'] as $row) {
                $account = Account::query()->findOrFail($row['account_id']);
                if ($row['nature'] === 'PL') {
                    AccountOpeningBalance::query()->updateOrCreate(
                        ['financial_year_id' => $nextFy->id, 'account_id' => $account->id],
                        [
                            'company_id' => $companyId,
                            'opening_balance_minor' => 0,
                            'opening_balance_type' => $account->normal_balance,
                        ]
                    );
                    continue;
                }

                if ($closingStockMinor !== null && $account->account_subtype === 'INVENTORY') {
                    $minor = $closingStockMinor;
                    $side = 'DR';
                } else {
                    $netClosingSigned = $row['closing_dr_minor'] - $row['closing_cr_minor'];
                    if ($account->id === $retainedAcc->id) {
                        // Credit profit increases Retained Earnings (negative signed); loss reduces it.
                        $netClosingSigned -= $netProfitMinor;
                    }
                    $minor = abs($netClosingSigned);
                    $side = $netClosingSigned >= 0 ? 'DR' : 'CR';
                }

                AccountOpeningBalance::query()->updateOrCreate(
                    ['financial_year_id' => $nextFy->id, 'account_id' => $account->id],
                    [
                        'company_id' => $companyId,
                        'opening_balance_minor' => $minor,
                        'opening_balance_type' => $side,
                    ]
                );
                if ($minor > 0) {
                    $rolledCount++;
                }
            }

            $branches = Branch::query()->where('company_id', $companyId)->get();
            foreach ($branches as $branch) {
                $this->coaSeeder->seedVoucherSeries($companyId, $branch->id, $nextFy->id, $branch->code, $nextFy->code);
            }

            $this->auditLog->append(
                companyId: $companyId,
                entityType: 'FINANCIAL_YEAR',
                entityId: $closingFy->id,
                action: 'YEAR_END_CLOSE',
                actor: $actor,
                before: $beforeFy,
                after: [
                    'closed_fy' => $closingFy->toArray(),
                    'next_fy_id' => $nextFy->id,
                    'net_profit_minor' => $netProfitMinor,
                    'rolled_accounts' => $rolledCount,
                ],
            );

            return [
                'closed_fy' => $closingFy->fresh(),
                'next_fy' => $nextFy,
                'net_profit_minor' => $netProfitMinor,
                'rolled_accounts' => $rolledCount,
            ];
        });
    }

    /**
     * Bind a user account to a company with a default branch and RBAC role assignment.
     */
    public function attachUserToCompany(
        int $companyId,
        int $userId,
        string $userEmail,
        string $roleCode = 'ADMIN',
        ?int $defaultBranchId = null,
        ?string $uiModeOverride = null,
        string $actor = 'system',
    ): CompanyUser {
        return DB::transaction(function () use (
            $companyId, $userId, $userEmail, $roleCode, $defaultBranchId, $uiModeOverride, $actor
        ): CompanyUser {
            $branchId = $defaultBranchId ?? Branch::query()
                ->where('company_id', $companyId)
                ->orderByDesc('is_head_office')
                ->value('id');

            $membership = CompanyUser::query()->updateOrCreate(
                ['company_id' => $companyId, 'user_id' => $userId],
                [
                    'default_branch_id' => $branchId,
                    'ui_mode_override' => $uiModeOverride,
                    'is_active' => true,
                ]
            );

            app(RbacAndApprovalService::class)->assignUserRole(
                companyId: $companyId,
                actorIdentifier: $userEmail,
                roleCode: $roleCode,
                actor: $actor,
            );

            return $membership;
        });
    }

    /**
     * Update Admin Store Settings: Business Category & Salesperson POS terminal controls.
     *
     * @param  array<string, mixed>  $posSettings
     */
    public function updateStoreSettings(
        int $companyId,
        string $businessCategory,
        array $posSettings,
        string $actor = 'system',
    ): Company {
        return DB::transaction(function () use ($companyId, $businessCategory, $posSettings, $actor): Company {
            $company = Company::query()->lockForUpdate()->findOrFail($companyId);
            $before = [
                'business_category' => $company->business_category,
                'pos_settings_json' => $company->pos_settings_json,
            ];

            $normalizedCat = BusinessCategories::normalizeCategory($businessCategory);
            $normalizedPos = BusinessCategories::normalizeSettings(array_merge(
                $company->resolvedPosSettings(),
                $posSettings,
            ));

            $company->business_category = $normalizedCat;
            $company->pos_settings_json = $normalizedPos;
            $company->save();

            $this->auditLog->append(
                companyId: $company->id,
                entityType: 'COMPANY',
                entityId: $company->id,
                action: 'STORE_SETTINGS_UPDATE',
                actor: $actor,
                before: $before,
                after: [
                    'business_category' => $company->business_category,
                    'pos_settings_json' => $company->pos_settings_json,
                ],
            );

            return $company->fresh();
        });
    }
}
