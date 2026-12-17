<?php

declare(strict_types=1);

namespace App\Domains\Consolidation\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Consolidation\Models\CompanyGroup;
use App\Domains\Consolidation\Models\CompanyGroupMember;
use App\Domains\Consolidation\Models\IntercompanyLink;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\CompanyUser;
use App\Domains\Organization\Models\FinancialYear;
use Illuminate\Support\Facades\DB;

/**
 * NetSuite/Odoo-grade Multi-Company Consolidation: automated intercompany mirror postings,
 * intercompany elimination tracking, and Group Consolidated Financial Statements.
 */
final class ConsolidationService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly FinancialReportService $reports,
        private readonly InventoryService $inventory,
    ) {}

    public function createGroup(string $code, string $name, string $reportingCurrency = 'INR'): CompanyGroup
    {
        $cleanCode = strtoupper(trim($code));
        if (CompanyGroup::query()->where('code', $cleanCode)->exists()) {
            throw new AccountingValidationException("Consolidation group code '{$cleanCode}' already exists.");
        }

        return CompanyGroup::query()->create([
            'code' => $cleanCode,
            'name' => trim($name),
            'reporting_currency' => strtoupper(trim($reportingCurrency)),
        ]);
    }

    public function assertUserGroupAccess(int $groupId, int $userId, bool $isSuperAdmin): void
    {
        $group = CompanyGroup::query()->findOrFail($groupId);
        if ($isSuperAdmin) {
            return;
        }

        $memberCompanyIds = CompanyGroupMember::query()
            ->where('company_group_id', $group->id)
            ->pluck('company_id');

        if ($memberCompanyIds->isEmpty()) {
            return;
        }

        $hasAccess = CompanyUser::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereIn('company_id', $memberCompanyIds)
            ->exists();

        if (! $hasAccess) {
            throw new AccountingValidationException('Cross-tenant access denied for requested consolidation group.');
        }
    }

    public function addMember(
        int $groupId,
        int $companyId,
        string $role = 'SUBSIDIARY',
        int $ownershipBps = 10000,
    ): CompanyGroupMember {
        CompanyGroup::query()->findOrFail($groupId);
        Company::query()->findOrFail($companyId);

        return CompanyGroupMember::query()->updateOrCreate(
            ['company_group_id' => $groupId, 'company_id' => $companyId],
            ['role' => strtoupper(trim($role)), 'ownership_bps' => $ownershipBps]
        );
    }

    /**
     * Atomically post mirror Intercompany Sale (Seller) and Intercompany Purchase (Buyer)
     * in a single DB transaction and record an IntercompanyLink for elimination.
     */
    public function postIntercompanyTransaction(
        int $groupId,
        int $sellerCompanyId,
        int $buyerCompanyId,
        int $amountMinor,
        string $txnDate,
        string $fyCode = '2026-27',
        string $narration = 'Intercompany Transfer',
        string $actor = 'group_cfo',
    ): IntercompanyLink {
        if ($sellerCompanyId === $buyerCompanyId) {
            throw new AccountingValidationException('Seller and buyer companies must differ for intercompany transactions.');
        }
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('Intercompany amountMinor must be > 0.');
        }

        return DB::transaction(function () use (
            $groupId, $sellerCompanyId, $buyerCompanyId, $amountMinor, $txnDate, $fyCode, $narration, $actor
        ): IntercompanyLink {
            CompanyGroupMember::query()->where('company_group_id', $groupId)->where('company_id', $sellerCompanyId)->firstOrFail();
            CompanyGroupMember::query()->where('company_group_id', $groupId)->where('company_id', $buyerCompanyId)->firstOrFail();

            $sellerBranchId = (int) Branch::query()->where('company_id', $sellerCompanyId)->orderByDesc('is_head_office')->value('id');
            $buyerBranchId = (int) Branch::query()->where('company_id', $buyerCompanyId)->orderByDesc('is_head_office')->value('id');
            $sellerFyId = (int) FinancialYear::query()->where('company_id', $sellerCompanyId)->where('code', $fyCode)->value('id');
            $buyerFyId = (int) FinancialYear::query()->where('company_id', $buyerCompanyId)->where('code', $fyCode)->value('id');

            $sellerRevId = (int) Account::query()->where('company_id', $sellerCompanyId)->where('code', '4001')->value('id');
            $buyerPurId = (int) Account::query()->where('company_id', $buyerCompanyId)->where('code', '5001')->value('id');
            $sellerIcArId = $this->resolveIntercompanyAccount($sellerCompanyId, '1299', 'Intercompany Receivable', 'SUNDRY_DR', 'DR', 'RECEIVABLE', $actor);
            $buyerIcApId = $this->resolveIntercompanyAccount($buyerCompanyId, '2099', 'Intercompany Payable', 'SUNDRY_CR', 'CR', 'PAYABLE', $actor);

            $sellerVoucher = $this->ledger->createVoucher(
                companyId: $sellerCompanyId,
                branchId: $sellerBranchId,
                financialYearId: $sellerFyId,
                voucherType: 'SALES',
                voucherDate: $txnDate,
                lines: [
                    new VoucherLineData($sellerIcArId, 'DR', $amountMinor, lineNarration: "IC Receivable: {$narration}"),
                    new VoucherLineData($sellerRevId, 'CR', $amountMinor, lineNarration: "IC Revenue: {$narration}"),
                ],
                narration: "IC Sale -> Co#{$buyerCompanyId}: {$narration}",
                actor: $actor,
            );

            $buyerVoucher = $this->ledger->createVoucher(
                companyId: $buyerCompanyId,
                branchId: $buyerBranchId,
                financialYearId: $buyerFyId,
                voucherType: 'PURCHASE',
                voucherDate: $txnDate,
                lines: [
                    new VoucherLineData($buyerPurId, 'DR', $amountMinor, lineNarration: "IC Purchase: {$narration}"),
                    new VoucherLineData($buyerIcApId, 'CR', $amountMinor, lineNarration: "IC Payable: {$narration}"),
                ],
                narration: "IC Purchase <- Co#{$sellerCompanyId}: {$narration}",
                actor: $actor,
            );

            return IntercompanyLink::query()->create([
                'company_group_id' => $groupId,
                'seller_company_id' => $sellerCompanyId,
                'buyer_company_id' => $buyerCompanyId,
                'seller_voucher_id' => $sellerVoucher->id,
                'buyer_voucher_id' => $buyerVoucher->id,
                'amount_minor' => $amountMinor,
                'txn_date' => $txnDate,
            ]);
        });
    }

    /**
     * Generate Group Consolidated Balance Sheet & P&L with automatic intercompany eliminations.
     *
     * @return array<string, mixed>
     */
    public function getConsolidatedStatements(int $groupId, string $fyCode = '2026-27'): array
    {
        $group = CompanyGroup::query()->with('members.company')->findOrFail($groupId);

        $rawAssets = 0;
        $rawLiabilitiesAndEquity = 0;
        $rawRevenue = 0;
        $rawExpense = 0;
        $rawNetProfit = 0;
        $entities = [];

        foreach ($group->members as $member) {
            $cid = $member->company_id;
            $fy = FinancialYear::query()->where('company_id', $cid)->where('code', $fyCode)->first();
            if (! $fy) {
                continue;
            }

            $stockVal = $this->inventory->getStockSummary($cid)['total_valuation_minor'];
            $pnl = $this->reports->getProfitAndLoss($cid, $fy->id, closingStockMinor: $stockVal);
            $bs = $this->reports->getBalanceSheet($cid, $fy->id, closingStockMinor: $stockVal);

            $rev = (int) ($pnl['trading']['total_direct_income_minor'] + $pnl['indirect']['total_indirect_income_minor']);
            $exp = (int) ($pnl['trading']['total_direct_expense_minor'] + $pnl['indirect']['total_indirect_expense_minor']);

            $rawRevenue += $rev;
            $rawExpense += $exp;
            $rawNetProfit += (int) $pnl['net_profit_minor'];
            $rawAssets += (int) $bs['total_assets_minor'];
            $rawLiabilitiesAndEquity += (int) $bs['total_liabilities_and_equity_minor'];

            $entities[] = [
                'company_id' => $cid,
                'code' => $member->company->code,
                'name' => $member->company->name,
                'role' => $member->role,
                'total_assets_minor' => (int) $bs['total_assets_minor'],
                'net_profit_minor' => (int) $pnl['net_profit_minor'],
            ];
        }

        $icEliminationMinor = (int) IntercompanyLink::query()
            ->where('company_group_id', $groupId)
            ->sum('amount_minor');

        $consAssets = max(0, $rawAssets - $icEliminationMinor);
        $consLiabEq = max(0, $rawLiabilitiesAndEquity - $icEliminationMinor);

        return [
            'group' => ['id' => $group->id, 'code' => $group->code, 'name' => $group->name, 'currency' => $group->reporting_currency],
            'fy_code' => $fyCode,
            'entities' => $entities,
            'intercompany_eliminated_minor' => $icEliminationMinor,
            'consolidated_pnl' => [
                'gross_revenue_minor' => $rawRevenue,
                'eliminated_ic_revenue_minor' => $icEliminationMinor,
                'consolidated_revenue_minor' => max(0, $rawRevenue - $icEliminationMinor),
                'consolidated_expense_minor' => max(0, $rawExpense - $icEliminationMinor),
                'consolidated_net_profit_minor' => $rawNetProfit,
            ],
            'consolidated_balance_sheet' => [
                'gross_assets_minor' => $rawAssets,
                'eliminated_ic_receivables_minor' => $icEliminationMinor,
                'consolidated_assets_minor' => $consAssets,
                'consolidated_liabilities_and_equity_minor' => $consLiabEq,
                'is_balanced' => $consAssets === $consLiabEq,
            ],
        ];
    }

    private function resolveIntercompanyAccount(
        int $companyId,
        string $code,
        string $name,
        string $groupCode,
        string $normalBalance,
        string $subtype,
        string $actor,
    ): int {
        $existingId = Account::query()->where('company_id', $companyId)->where('code', $code)->value('id');
        if ($existingId !== null) {
            return (int) $existingId;
        }

        $groupId = (int) AccountGroup::query()
            ->where('company_id', $companyId)
            ->where('code', $groupCode)
            ->value('id');

        return $this->ledger->createAccount(
            companyId: $companyId,
            groupId: $groupId,
            code: $code,
            name: $name,
            normalBalance: $normalBalance,
            accountSubtype: $subtype,
            actor: $actor,
        )->id;
    }
}
