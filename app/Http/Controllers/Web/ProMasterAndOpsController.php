<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Assets\Services\DepreciationService;
use App\Domains\Assets\Services\FixedAssetService;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Banking\Services\MultiCurrencyService;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Governance\Services\UdfAttachmentPrintService;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\ManufacturingAndJobWorkService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Organization\Support\BusinessCategories;
use App\Domains\Parties\Services\InterestService;
use App\Domains\Parties\Services\RecurringAndPortalService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Taxation\Models\TdsSection;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Http\Controllers\Controller;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Completes Pro/Simple/POS/Portal parity for Masters, Budgets, Recurring Templates,
 * Manufacturing & Job Work, POS Session Close, Banking/Tax/Assets/Payroll/Governance extras,
 * and public Customer Portal & UPI Link pages.
 */
final class ProMasterAndOpsController extends Controller
{
    /**
     * @return array{company: Company, branch: Branch, fy: FinancialYear}
     */
    private function resolveContext(Request $request, TenantContext $ctx): array
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403, 'No active company context.');

        if ($request->filled('company_id')) {
            abort_unless((int) $request->input('company_id') === $company->id, 403, 'Company context mismatch.');
        }

        return ['company' => $company, 'branch' => $branch, 'fy' => $fy];
    }

    public function storeBranch(Request $request, TenantContext $ctx, OrganizationService $org): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:150'],
            'state_code' => ['required', 'string', 'max:10'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $b = $org->createBranch(
                companyId: $company->id,
                code: $data['code'],
                name: $data['name'],
                stateCode: $data['state_code'],
                gstin: $data['gstin'] ?? null,
                address: $data['address'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created branch {$b->code} · {$b->name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function storeFinancialYear(Request $request, TenantContext $ctx): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:24'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $cleanCode = strtoupper(trim($data['code']));
        if (FinancialYear::query()->where('company_id', $company->id)->where('code', $cleanCode)->exists()) {
            return back()->withErrors(['enterprise' => "Financial year {$cleanCode} already exists."]);
        }

        $makeActive = (bool) ($data['is_active'] ?? false);
        if ($makeActive) {
            FinancialYear::query()->where('company_id', $company->id)->update(['is_active' => false]);
        }

        $fy = FinancialYear::query()->create([
            'company_id' => $company->id,
            'code' => $cleanCode,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'is_closed' => false,
            'is_active' => $makeActive,
        ]);

        if ($makeActive && $request->hasSession()) {
            $request->session()->put('active_fy_id', $fy->id);
        }

        return back()->with('flash', "Created financial year {$fy->code}.");
    }

    public function setPeriodLock(Request $request, TenantContext $ctx, OrganizationService $org): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'financial_year_id' => ['nullable', 'integer'],
            'lock_date' => ['nullable', 'date_format:Y-m-d'],
            'is_closed' => ['nullable', 'boolean'],
        ]);

        try {
            $updated = $org->setPeriodLock(
                companyId: $company->id,
                financialYearId: (int) ($data['financial_year_id'] ?? $fy->id),
                lockDate: $data['lock_date'] ?? null,
                isClosed: isset($data['is_closed']) ? (bool) $data['is_closed'] : null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Updated lock settings for FY {$updated->code}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function closeFinancialYear(Request $request, int $fyId, TenantContext $ctx, OrganizationService $org): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'next_fy_code' => ['required', 'string', 'max:24'],
            'next_start_date' => ['required', 'date_format:Y-m-d'],
            'next_end_date' => ['required', 'date_format:Y-m-d', 'after:next_start_date'],
            'closing_stock' => ['nullable', 'string'],
        ]);

        try {
            $res = $org->closeFinancialYearAndRollForward(
                companyId: $company->id,
                closingFyId: $fyId,
                nextFyCode: $data['next_fy_code'],
                nextStartDate: $data['next_start_date'],
                nextEndDate: $data['next_end_date'],
                closingStockMinor: ! empty($data['closing_stock']) ? Money::toMinor($data['closing_stock']) : null,
                actor: $this->actorEmail($request),
            );

            if (isset($res['next_fy']->id) && $request->hasSession()) {
                $request->session()->put('active_fy_id', $res['next_fy']->id);
            }

            return back()->with('flash', "Year-end closed and balances rolled into FY {$res['next_fy']->code}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function storeAccountGroup(Request $request, TenantContext $ctx, LedgerService $ledger): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'parent_group_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'affects_gross_profit' => ['nullable', 'boolean'],
        ]);

        try {
            $grp = $ledger->createAccountGroup(
                companyId: $company->id,
                code: $data['code'],
                name: $data['name'],
                parentGroupId: (int) $data['parent_group_id'],
                affectsGrossProfit: isset($data['affects_gross_profit']) ? (bool) $data['affects_gross_profit'] : null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created account group {$grp->name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['coa' => $e->getMessage()]);
        }
    }

    public function setOpeningBalance(Request $request, int $accountId, TenantContext $ctx, LedgerService $ledger): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'amount' => ['required', 'string'],
            'balance_type' => ['required', 'in:DR,CR'],
        ]);

        try {
            $ledger->setAccountOpeningBalance(
                companyId: $company->id,
                financialYearId: $fy->id,
                accountId: $accountId,
                openingBalanceMinor: Money::toMinor($data['amount']),
                openingBalanceType: $data['balance_type'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Updated opening balance for ledger #{$accountId}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['coa' => $e->getMessage()]);
        }
    }

    public function storeCostCentre(Request $request, TenantContext $ctx, LedgerService $ledger): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $cc = $ledger->createCostCentre(
                companyId: $company->id,
                code: $data['code'],
                name: $data['name'],
                category: $data['category'] ?? 'PRIMARY',
                branchId: $branch->id,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created cost centre {$cc->code} · {$cc->name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['budgets' => $e->getMessage()]);
        }
    }

    public function storeBudget(Request $request, TenantContext $ctx, LedgerService $ledger): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'period_type' => ['required', 'in:ANNUAL,QUARTERLY,MONTHLY'],
            'account_id' => ['required', 'integer'],
            'cost_centre_id' => ['nullable', 'integer'],
            'amount' => ['required', 'string'],
        ]);

        try {
            $budget = $ledger->createBudget(
                companyId: $company->id,
                financialYearId: $fy->id,
                code: $data['code'],
                name: $data['name'],
                periodType: $data['period_type'],
                lines: [[
                    'account_id' => (int) $data['account_id'],
                    'cost_centre_id' => ! empty($data['cost_centre_id']) ? (int) $data['cost_centre_id'] : null,
                    'period_start' => $fy->start_date->format('Y-m-d'),
                    'period_end' => $fy->end_date->format('Y-m-d'),
                    'amount_minor' => Money::toMinor($data['amount']),
                ]],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created budget {$budget->code} · {$budget->name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['budgets' => $e->getMessage()]);
        }
    }

    public function approveVoucher(Request $request, int $voucherId, TenantContext $ctx, LedgerService $ledger): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        try {
            $v = $ledger->approveAndPostVoucher($company->id, $voucherId, $this->actorEmail($request));

            return back()->with('flash', "Approved and posted voucher {$v->voucher_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['voucher' => $e->getMessage()]);
        }
    }

    public function cancelVoucher(Request $request, int $voucherId, TenantContext $ctx, LedgerService $ledger): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        try {
            $v = $ledger->cancelDraftVoucher($company->id, $voucherId, $this->actorEmail($request), (string) $request->input('reason', 'Cancelled by user'));

            return back()->with('flash', "Cancelled draft voucher {$v->voucher_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['voucher' => $e->getMessage()]);
        }
    }

    public function storeRecurringTemplate(Request $request, TenantContext $ctx, RecurringAndPortalService $rec): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'template_type' => ['required', 'in:TAX_INVOICE,JOURNAL,PAYMENT,RECEIPT'],
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'frequency' => ['required', 'in:DAILY,WEEKLY,MONTHLY,QUARTERLY,YEARLY'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'party_id' => ['nullable', 'integer'],
            'dr_account_id' => ['nullable', 'integer'],
            'cr_account_id' => ['nullable', 'integer'],
            'amount' => ['required', 'string'],
            'description' => ['nullable', 'string', 'max:240'],
        ]);

        try {
            $amtMinor = Money::toMinor($data['amount']);
            if ($data['template_type'] === 'TAX_INVOICE') {
                abort_if(empty($data['party_id']), 422, 'Select a party for recurring Tax Invoice.');
                $payload = [
                    'lines' => [[
                        'description' => ! empty($data['description']) ? $data['description'] : $data['name'],
                        'quantity' => '1',
                        'unit_price_minor' => $amtMinor,
                        'gst_rate_bps' => 1800,
                    ]],
                    'notes' => $data['name'],
                ];
            } else {
                abort_if(empty($data['dr_account_id']) || empty($data['cr_account_id']), 422, 'Select DR and CR ledgers.');
                $payload = [
                    'lines' => [
                        ['account_id' => (int) $data['dr_account_id'], 'entry_type' => 'DR', 'amount_minor' => $amtMinor],
                        ['account_id' => (int) $data['cr_account_id'], 'entry_type' => 'CR', 'amount_minor' => $amtMinor],
                    ],
                    'narration' => ! empty($data['description']) ? $data['description'] : $data['name'],
                ];
            }

            $tpl = $rec->createTemplate(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                templateType: $data['template_type'],
                code: $data['code'],
                name: $data['name'],
                frequency: $data['frequency'],
                startDate: $data['start_date'],
                payload: $payload,
                partyId: ! empty($data['party_id']) ? (int) $data['party_id'] : null,
            );

            return back()->with('flash', "Created recurring template {$tpl->code}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['recurring' => $e->getMessage()]);
        }
    }

    public function processRecurringTemplates(Request $request, TenantContext $ctx, RecurringAndPortalService $rec): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $runDate = (string) $request->input('run_date', date('Y-m-d'));

        try {
            $generated = $rec->processDueTemplates($company->id, $runDate, $this->actorEmail($request));

            return back()->with('flash', 'Processed '.count($generated).' due recurring template(s).');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['recurring' => $e->getMessage()]);
        }
    }

    public function groupDrillDown(Request $request, string $groupCode, TenantContext $ctx, FinancialReportService $reports): JsonResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        return response()->json([
            'data' => $reports->getGroupDrillDown($company->id, $fy->id, $groupCode),
        ]);
    }

    public function calculatePartyInterest(Request $request, int $partyId, TenantContext $ctx, InterestService $interest): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'as_of_date' => ['required', 'date_format:Y-m-d'],
            'post_to_ledger' => ['nullable', 'boolean'],
        ]);

        try {
            $res = $interest->calculateForParty(
                companyId: $company->id,
                partyId: $partyId,
                asOfDate: $data['as_of_date'],
                postToLedger: (bool) ($data['post_to_ledger'] ?? false),
                actor: $this->actorEmail($request),
            );

            $totalMinor = (int) collect($res)->sum('interest_minor');

            return back()->with('flash', count($res).' interest entry(s) calculated: INR '.Money::fromMinor($totalMinor));
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['party' => $e->getMessage()]);
        }
    }

    public function capitalizePurchaseBill(Request $request, int $documentId, TenantContext $ctx, FixedAssetService $fa): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'category_id' => ['required', 'integer'],
            'asset_code' => ['required', 'string', 'max:48'],
            'asset_name' => ['required', 'string', 'max:200'],
            'put_to_use_date' => ['nullable', 'date_format:Y-m-d'],
            'location_name' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $asset = $fa->capitalizeFromPurchaseBill(
                companyId: $company->id,
                financialYearId: $fy->id,
                documentId: $documentId,
                categoryId: (int) $data['category_id'],
                assetCode: $data['asset_code'],
                assetName: $data['asset_name'],
                putToUseDate: $data['put_to_use_date'] ?? null,
                locationName: $data['location_name'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Capitalized asset {$asset->asset_code} from bill.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function settleForeignDocument(Request $request, int $documentId, TenantContext $ctx, MultiCurrencyService $fx): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'foreign_amount' => ['required', 'string'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'settlement_rate' => ['nullable', 'string'],
            'reference_no' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $fx->settleForeignDocument(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                documentId: $documentId,
                bankAccountId: (int) $data['bank_account_id'],
                foreignAmountMinor: Money::toMinor($data['foreign_amount']),
                settlementDate: $data['settlement_date'],
                settlementRate: $data['settlement_rate'] ?? null,
                referenceNo: $data['reference_no'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Settled foreign document #{$documentId} with AS-11 FX.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function cancelEInvoice(Request $request, int $documentId, TenantContext $ctx, EInvoiceAndEwayService $einv): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $einv->cancelEInvoice($company->id, $documentId, $data['reason'] ?? 'Data Entry Mistake', $this->actorEmail($request));

            return back()->with('flash', "Cancelled e-Invoice IRN for document #{$documentId}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function storeUnit(Request $request, TenantContext $ctx, InventoryService $inventory): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'name' => ['required', 'string', 'max:80'],
            'decimal_places' => ['nullable', 'integer', 'min:0', 'max:6'],
        ]);

        $unit = $inventory->createUnit($company->id, $data['code'], $data['name'], (int) ($data['decimal_places'] ?? 2));

        return back()->with('flash', "Unit {$unit->code} ready.");
    }

    public function storeUnitConversion(Request $request, TenantContext $ctx, InventoryService $inventory): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'from_unit_id' => ['required', 'integer'],
            'to_unit_id' => ['required', 'integer', 'different:from_unit_id'],
            'factor' => ['required', 'numeric', 'gt:0'],
            'item_id' => ['nullable', 'integer'],
        ]);

        try {
            $inventory->addUnitConversion(
                companyId: $company->id,
                fromUnitId: (int) $data['from_unit_id'],
                toUnitId: (int) $data['to_unit_id'],
                factor: (string) $data['factor'],
                itemId: ! empty($data['item_id']) ? (int) $data['item_id'] : null,
            );

            return back()->with('flash', 'Saved unit conversion factor.');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function storeGodown(Request $request, TenantContext $ctx, InventoryService $inventory): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:250'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        try {
            $g = $inventory->createGodown(
                companyId: $company->id,
                branchId: $branch->id,
                code: $data['code'],
                name: $data['name'],
                isDefault: (bool) ($data['is_default'] ?? false),
                address: $data['address'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created godown {$g->code} · {$g->name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function recordStockInward(Request $request, TenantContext $ctx, InventoryService $inventory): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['required', 'string'],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'movement_type' => ['nullable', 'in:OPENING,PURCHASE_IN,ADJUSTMENT_IN'],
            'batch_no' => ['nullable', 'string', 'max:60'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        try {
            $inventory->recordInward(
                companyId: $company->id,
                branchId: $branch->id,
                godownId: (int) $data['godown_id'],
                itemId: (int) $data['item_id'],
                qty: (string) $data['qty'],
                unitCostMinor: Money::toMinor($data['unit_cost']),
                movementDate: $data['movement_date'],
                movementType: $data['movement_type'] ?? 'OPENING',
                batchNo: $data['batch_no'] ?? null,
                expiryDate: $data['expiry_date'] ?? null,
            );

            return back()->with('flash', "Recorded inward stock ({$data['qty']} units).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function recordPhysicalVerification(Request $request, TenantContext $ctx, InventoryService $inventory): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'count_date' => ['required', 'date_format:Y-m-d'],
            'item_id' => ['required', 'integer'],
            'counted_qty' => ['required', 'numeric', 'min:0'],
            'post_stock_journal' => ['nullable', 'boolean'],
        ]);

        try {
            $inventory->recordPhysicalVerification(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                godownId: (int) $data['godown_id'],
                countDate: $data['count_date'],
                counts: [['item_id' => (int) $data['item_id'], 'counted_qty' => (string) $data['counted_qty']]],
                postStockJournal: (bool) ($data['post_stock_journal'] ?? true),
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Physical verification posted for {$data['count_date']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function storePriceList(Request $request, TenantContext $ctx, PricingAndPosService $pricing): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'tier' => ['required', 'in:RETAIL,WHOLESALE,DEALER,CUSTOM'],
            'item_id' => ['required', 'integer'],
            'unit_price' => ['required', 'string'],
            'min_qty' => ['nullable', 'numeric', 'gt:0'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:90'],
        ]);

        try {
            $pl = $pricing->createPriceList(
                companyId: $company->id,
                code: $data['code'],
                name: $data['name'],
                tier: $data['tier'],
                entries: [[
                    'item_id' => (int) $data['item_id'],
                    'min_qty' => (string) ($data['min_qty'] ?? '1'),
                    'unit_price_minor' => Money::toMinor($data['unit_price']),
                    'discount_bps' => (int) round((float) ($data['discount_pct'] ?? 0) * 100),
                ]],
            );

            return back()->with('flash', "Price list {$pl->code} created.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function storeBom(Request $request, TenantContext $ctx, ManufacturingAndJobWorkService $mfg): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'finished_item_id' => ['required', 'integer'],
            'component_item_id' => ['required', 'integer', 'different:finished_item_id'],
            'code' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:150'],
            'output_qty' => ['required', 'numeric', 'gt:0'],
            'component_qty' => ['required', 'numeric', 'gt:0'],
            'overhead_cost' => ['nullable', 'string'],
        ]);

        try {
            $bom = $mfg->createBom(
                companyId: $company->id,
                finishedItemId: (int) $data['finished_item_id'],
                code: $data['code'],
                name: $data['name'],
                outputQty: (string) $data['output_qty'],
                overheadCostMinor: Money::toMinor((string) ($data['overhead_cost'] ?? '0')),
                components: [[
                    'component_item_id' => (int) $data['component_item_id'],
                    'qty_required' => (string) $data['component_qty'],
                ]],
            );

            return back()->with('flash', "BOM {$bom->code} created.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['manufacturing' => $e->getMessage()]);
        }
    }

    public function runProduction(Request $request, int $bomId, TenantContext $ctx, ManufacturingAndJobWorkService $mfg): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'raw_godown_id' => ['required', 'integer'],
            'finished_godown_id' => ['required', 'integer'],
            'batches_multiplier' => ['required', 'numeric', 'gt:0'],
            'production_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $mfg->executeProductionRun(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                bomId: $bomId,
                rawGodownId: (int) $data['raw_godown_id'],
                finishedGodownId: (int) $data['finished_godown_id'],
                batchesMultiplier: (string) $data['batches_multiplier'],
                productionDate: $data['production_date'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Production run posted for BOM #{$bomId}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['manufacturing' => $e->getMessage()]);
        }
    }

    public function issueJobWork(Request $request, TenantContext $ctx, ManufacturingAndJobWorkService $mfg): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'godown_id' => ['required', 'integer'],
            'finished_item_id' => ['required', 'integer'],
            'expected_finished_qty' => ['required', 'numeric', 'gt:0'],
            'material_item_id' => ['required', 'integer'],
            'material_qty' => ['required', 'numeric', 'gt:0'],
            'challan_no' => ['required', 'string', 'max:40'],
            'challan_date' => ['required', 'date_format:Y-m-d'],
            'labor_charge' => ['nullable', 'string'],
        ]);

        try {
            $jw = $mfg->issueForJobWork(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                partyId: (int) $data['party_id'],
                godownId: (int) $data['godown_id'],
                finishedItemId: (int) $data['finished_item_id'],
                expectedFinishedQty: (string) $data['expected_finished_qty'],
                challanNo: $data['challan_no'],
                challanDate: $data['challan_date'],
                materials: [['item_id' => (int) $data['material_item_id'], 'qty' => (string) $data['material_qty']]],
                laborChargeMinor: Money::toMinor((string) ($data['labor_charge'] ?? '0')),
            );

            return back()->with('flash', "Issued job work challan {$jw->challan_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['manufacturing' => $e->getMessage()]);
        }
    }

    public function receiveJobWork(Request $request, int $orderId, TenantContext $ctx, ManufacturingAndJobWorkService $mfg): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'received_finished_qty' => ['required', 'numeric', 'gt:0'],
            'receipt_date' => ['required', 'date_format:Y-m-d'],
            'labor_charge' => ['nullable', 'string'],
        ]);

        try {
            $jw = $mfg->receiveFromJobWork(
                companyId: $company->id,
                orderId: $orderId,
                receivedFinishedQty: (string) $data['received_finished_qty'],
                receiptDate: $data['receipt_date'],
                laborChargeMinor: Money::toMinor((string) ($data['labor_charge'] ?? '0')),
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Received finished goods for {$jw->challan_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['manufacturing' => $e->getMessage()]);
        }
    }

    public function closePosSession(Request $request, int $sessionId, TenantContext $ctx, PricingAndPosService $pos): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'counted_cash' => ['required', 'string'],
        ]);

        try {
            $closed = $pos->closeSession($company->id, $sessionId, Money::toMinor($data['counted_cash']));
            $showTotals = (bool) ($company->resolvedPosSettings()['show_shift_totals_on_pos'] ?? false);

            return back()->with(
                'flash',
                $showTotals
                    ? "Closed POS shift {$closed->counter_code} (Variance: ".Money::formatIndian((int) $closed->cash_variance_minor).').'
                    : "Closed POS shift {$closed->counter_code} cleanly."
            );
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function adjustPosDrawer(Request $request, int $sessionId, TenantContext $ctx, PricingAndPosService $pos): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'direction' => ['required', 'in:IN,OUT'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $session = $pos->adjustDrawerCash(
                companyId: $company->id,
                sessionId: $sessionId,
                direction: $data['direction'],
                amountMinor: Money::toMinor((string) $data['amount']),
                reason: $data['reason'] ?? 'Counter Cash Adjustment',
                actor: $this->actorEmail($request),
            );
            $showTotals = (bool) ($company->resolvedPosSettings()['show_shift_totals_on_pos'] ?? false);

            return back()->with(
                'flash',
                $showTotals
                    ? "Drawer {$data['direction']} recorded ({$session->counter_code} Expected: ".Money::formatIndian((int) $session->expected_cash_minor).').'
                    : "Drawer {$data['direction']} entry saved ({$session->counter_code})."
            );
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function receivePosOrder(Request $request, TenantContext $ctx, PricingAndPosService $pos): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'pos_session_id' => ['required', 'integer'],
            'purchase_order_id' => ['nullable', 'integer'],
            'godown_id' => ['nullable', 'integer'],
            'supplier_id' => ['nullable', 'integer'],
            'challan_no' => ['nullable', 'string', 'max:80'],
            'receive_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.source_line_id' => ['nullable', 'integer'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0'],
            'lines.*.batch_no' => ['nullable', 'string', 'max:64'],
            'lines.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'lines.*.serial_nos' => ['nullable', 'array'],
            'lines.*.serial_nos.*' => ['string', 'max:64'],
        ]);

        try {
            $godownId = ! empty($data['godown_id'])
                ? (int) $data['godown_id']
                : (int) \App\Domains\Inventory\Models\Godown::query()
                    ->where('company_id', $company->id)
                    ->where('branch_id', $branch->id)
                    ->orderByDesc('is_default')
                    ->value('id');

            if (! $godownId) {
                $godownId = (int) \App\Domains\Inventory\Models\Godown::query()
                    ->where('company_id', $company->id)
                    ->orderByDesc('is_default')
                    ->value('id');
            }

            $res = $pos->receivePurchaseOrderAtPos(
                companyId: $company->id,
                sessionId: (int) $data['pos_session_id'],
                purchaseOrderId: ! empty($data['purchase_order_id']) ? (int) $data['purchase_order_id'] : null,
                godownId: $godownId,
                receiveDate: $data['receive_date'],
                lines: $data['lines'],
                supplierId: ! empty($data['supplier_id']) ? (int) $data['supplier_id'] : null,
                challanNo: $data['challan_no'] ?? null,
                actor: $this->actorEmail($request),
            );

            $label = $res['grn']
                ? "Received {$res['received_lines']} item(s) against PO {$res['po']?->doc_no} (GRN {$res['grn']->doc_no})."
                : "Received {$res['received_lines']} stock item(s) at POS counter.";

            return back()->with('flash', $label);
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function updateStoreSettings(Request $request, TenantContext $ctx, OrganizationService $org): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'business_category' => ['required', 'in:'.implode(',', BusinessCategories::CODES)],
            'show_shift_totals_on_pos' => ['nullable', 'boolean'],
            'allow_pos_returns' => ['nullable', 'boolean'],
            'allow_item_discount' => ['nullable', 'boolean'],
            'allow_global_discount' => ['nullable', 'boolean'],
            'pos_mode' => ['nullable', 'in:SALE_ONLY,SALE_AND_RECEIVE'],
        ]);

        try {
            $updated = $org->updateStoreSettings(
                companyId: $company->id,
                businessCategory: $data['business_category'],
                posSettings: [
                    'show_shift_totals_on_pos' => (bool) ($data['show_shift_totals_on_pos'] ?? false),
                    'allow_pos_returns' => (bool) ($data['allow_pos_returns'] ?? false),
                    'allow_item_discount' => (bool) ($data['allow_item_discount'] ?? true),
                    'allow_global_discount' => (bool) ($data['allow_global_discount'] ?? false),
                    'pos_mode' => $data['pos_mode'] ?? 'SALE_AND_RECEIVE',
                ],
                actor: $this->actorEmail($request),
            );

            $meta = BusinessCategories::catalog()[$updated->resolvedBusinessCategory()] ?? null;
            $label = $meta['label'] ?? $updated->resolvedBusinessCategory();

            return back()->with('flash', "Updated store category to {$label} & synced POS/Dashboard settings.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['settings' => $e->getMessage()]);
        }
    }

    public function returnPosBill(Request $request, int $posInvoiceId, TenantContext $ctx, PricingAndPosService $pos): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'return_date' => ['nullable', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $returned = $pos->returnPosBill(
                companyId: $company->id,
                posInvoiceId: $posInvoiceId,
                returnDate: $data['return_date'] ?? date('Y-m-d'),
                reason: $data['reason'] ?? 'Customer Return at POS',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Returned POS Bill {$returned->receipt_no} & restored inventory.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function storeRateSlab(Request $request, TenantContext $ctx, GstReturnService $gst): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'hsn_sac' => ['required', 'string', 'max:16'],
            'description' => ['required', 'string', 'max:180'],
            'gst_rate_pct' => ['required', 'numeric', 'min:0', 'max:40'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ]);

        $slab = $gst->defineRateSlab(
            companyId: $company->id,
            hsnSac: $data['hsn_sac'],
            description: $data['description'],
            gstRateBps: (int) round((float) $data['gst_rate_pct'] * 100),
            effectiveFrom: $data['effective_from'],
        );

        return back()->with('flash', "Saved HSN/SAC rate slab {$slab->hsn_sac}.");
    }

    public function storeLowerCertificate(Request $request, TenantContext $ctx, TdsTcsService $tds): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'section_code' => ['required', 'string', 'max:20'],
            'certificate_no' => ['required', 'string', 'max:48'],
            'approved_rate_pct' => ['required', 'numeric', 'min:0', 'max:30'],
            'limit_amount' => ['nullable', 'string'],
        ]);

        try {
            if (TdsSection::query()->where('company_id', $company->id)->doesntExist()) {
                $tds->seedStandardSections($company->id);
            }

            $cert = $tds->addLowerCertificate(
                companyId: $company->id,
                partyId: (int) $data['party_id'],
                sectionCode: $data['section_code'],
                certificateNo: $data['certificate_no'],
                approvedRateBps: (int) round((float) $data['approved_rate_pct'] * 100),
                validFrom: $fy->start_date->format('Y-m-d'),
                validTo: $fy->end_date->format('Y-m-d'),
                limitMinor: Money::toMinor((string) ($data['limit_amount'] ?? '0')),
            );

            return back()->with('flash', "Saved Form 13 lower TDS certificate {$cert->certificate_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function seedBankMappers(Request $request, TenantContext $ctx, BankAccountAndStatementService $banks): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $banks->seedDefaultBankMappers($company->id);

        return back()->with('flash', 'Seeded default bank CSV/OFX mapper profiles.');
    }

    public function storeBankMapper(Request $request, TenantContext $ctx, BankAccountAndStatementService $banks): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'profile_code' => ['required', 'string', 'max:48'],
            'bank_name' => ['required', 'string', 'max:120'],
            'source_format' => ['required', 'in:CSV,XLSX,OFX'],
            'date_column' => ['required', 'string', 'max:64'],
            'date_format' => ['required', 'string', 'max:32'],
            'narration_column' => ['required', 'string', 'max:64'],
            'debit_column' => ['nullable', 'string', 'max:64'],
            'credit_column' => ['nullable', 'string', 'max:64'],
            'amount_column' => ['nullable', 'string', 'max:64'],
        ]);

        $mapper = $banks->createMapperProfile($company->id, $data);

        return back()->with('flash', "Created mapper profile {$mapper->profile_code}.");
    }

    public function createVoucherFromBankLine(Request $request, int $lineId, TenantContext $ctx, BankReconciliationService $brs): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'counter_account_id' => ['required', 'integer'],
            'cost_centre_id' => ['nullable', 'integer'],
            'narration' => ['nullable', 'string', 'max:240'],
        ]);

        try {
            $res = $brs->createVoucherAndReconcile(
                companyId: $company->id,
                bankAccountId: (int) $data['bank_account_id'],
                branchId: $branch->id,
                financialYearId: $fy->id,
                bankStatementLineId: $lineId,
                counterAccountId: (int) $data['counter_account_id'],
                costCentreId: ! empty($data['cost_centre_id']) ? (int) $data['cost_centre_id'] : null,
                narration: $data['narration'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created voucher {$res['voucher']->voucher_no} & reconciled bank line.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function storeChequeBook(Request $request, TenantContext $ctx, ChequeAndUpiService $cheques): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'book_name' => ['required', 'string', 'max:100'],
            'start_number' => ['required', 'integer', 'min:1'],
            'end_number' => ['required', 'integer', 'gte:start_number'],
        ]);

        try {
            $book = $cheques->createChequeBook(
                companyId: $company->id,
                bankAccountId: (int) $data['bank_account_id'],
                bookName: $data['book_name'],
                startNumber: (int) $data['start_number'],
                endNumber: (int) $data['end_number'],
            );

            return back()->with('flash', "Cheque book {$book->book_name} created.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function printChequeLeaf(Request $request, int $chequeId, TenantContext $ctx, ChequeAndUpiService $cheques): JsonResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        return response()->json([
            'data' => $cheques->generateChequePrintPayload($company->id, $chequeId),
        ]);
    }

    public function collectUpi(Request $request, int $upiRequestId, TenantContext $ctx, ChequeAndUpiService $cheques): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'utr_no' => ['required', 'string', 'max:64'],
            'collection_date' => ['required', 'date_format:Y-m-d'],
            'counter_account_id' => ['nullable', 'integer'],
        ]);

        try {
            $req = $cheques->recordUpiCollection(
                companyId: $company->id,
                upiRequestId: $upiRequestId,
                utrNo: $data['utr_no'],
                collectionDate: $data['collection_date'],
                counterAccountId: ! empty($data['counter_account_id']) ? (int) $data['counter_account_id'] : null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Collected UPI {$req->txn_ref} (UTR {$req->utr_no}).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function seedCurrencies(Request $request, TenantContext $ctx, MultiCurrencyService $fx): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $fx->seedIndianCurrencyDefaults($company->id);

        return back()->with('flash', 'Seeded default currencies (INR, USD, EUR, GBP, AED).');
    }

    public function storeAssetCategory(Request $request, TenantContext $ctx, FixedAssetService $fa): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'book_method' => ['required', 'in:SLM,WDV'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            'book_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
            'it_act_block_name' => ['required', 'string', 'max:120'],
            'it_act_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);

        try {
            $cat = $fa->createCategory($company->id, [
                'code' => $data['code'],
                'name' => $data['name'],
                'default_book_method' => $data['book_method'],
                'default_book_useful_life_months' => (int) $data['useful_life_months'],
                'default_book_rate_bps' => (int) $data['book_rate_bps'],
                'it_act_block_name' => $data['it_act_block_name'],
                'default_it_act_rate_bps' => (int) $data['it_act_rate_bps'],
            ]);

            return back()->with('flash', "Created asset category {$cat->name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function runItDepreciation(Request $request, TenantContext $ctx, DepreciationService $dep): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        try {
            $res = $dep->runIncomeTaxDepreciationSchedule($company->id, $fy->id, $this->actorEmail($request));

            return back()->with('flash', 'IT Act WDV schedule refreshed: INR '.Money::fromMinor((int) ($res['total_it_act_depreciation_minor'] ?? 0)));
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function impairAsset(Request $request, int $assetId, TenantContext $ctx, FixedAssetService $fa): RedirectResponse
    {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'impairment_date' => ['required', 'date_format:Y-m-d'],
            'recoverable_amount' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $fa->impairAsset(
                companyId: $company->id,
                financialYearId: $fy->id,
                assetId: $assetId,
                impairmentDate: $data['impairment_date'],
                recoverableAmountMinor: Money::toMinor($data['recoverable_amount']),
                reason: $data['reason'] ?? 'Impairment loss per AS-28 / Ind AS 36',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Recorded AS-28 impairment for asset #{$assetId}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function updateSalaryStructure(Request $request, int $employeeId, TenantContext $ctx, PayrollRunService $payroll): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'basic_monthly' => ['required', 'string'],
            'hra_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'special_allowance' => ['nullable', 'string'],
        ]);

        try {
            $components = [
                ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor($data['basic_monthly'])],
                ['head_code' => 'HRA', 'percentage_bps' => (int) round((float) ($data['hra_pct'] ?? 40) * 100)],
            ];
            if (! empty($data['special_allowance']) && Money::toMinor($data['special_allowance']) > 0) {
                $components[] = ['head_code' => 'CONV', 'monthly_amount_minor' => Money::toMinor($data['special_allowance'])];
            }

            $payroll->assignSalaryStructure($company->id, $employeeId, $data['effective_from'], $components);

            return back()->with('flash', "Updated salary structure for employee #{$employeeId}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function submitApproval(Request $request, TenantContext $ctx, RbacAndApprovalService $rbac): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'entity_type' => ['required', 'in:VOUCHER,COMMERCIAL_DOCUMENT'],
            'entity_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'remarks' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            $req = $rbac->submitApprovalRequest(
                companyId: $company->id,
                entityType: $data['entity_type'],
                entityId: (int) $data['entity_id'],
                amountMinor: Money::toMinor($data['amount']),
                requestedBy: $this->actorEmail($request),
                branchId: $branch->id,
                remarks: $data['remarks'] ?? null,
            );

            return back()->with('flash', "Submitted approval request #{$req->id}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function storeAttachment(Request $request, TenantContext $ctx, UdfAttachmentPrintService $uap): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:48'],
            'entity_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $att = $uap->storeAttachment(
            companyId: $company->id,
            entityType: $data['entity_type'],
            entityId: (int) $data['entity_id'],
            originalFilename: $file->getClientOriginalName(),
            mimeType: $file->getClientMimeType() ?: 'application/octet-stream',
            rawBinaryContent: (string) $file->get(),
            uploadedBy: $this->actorEmail($request),
        );

        return back()->with('flash', "Attached {$att->original_filename} (SHA-256 checksum recorded).");
    }

    public function verifyAttachment(Request $request, int $attachmentId, TenantContext $ctx, UdfAttachmentPrintService $uap): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $valid = $uap->verifyAttachmentChecksum($company->id, $attachmentId);

        if ($valid) {
            return back()->with('flash', "Attachment #{$attachmentId} SHA-256 verified OK.");
        }

        return back()->withErrors(['enterprise' => 'Attachment checksum mismatch!']);
    }

    public function setUdfValues(Request $request, TenantContext $ctx, UdfAttachmentPrintService $uap): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:48'],
            'entity_id' => ['required', 'integer'],
            'field_key' => ['required', 'string', 'max:64'],
            'field_value' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $uap->setEntityCustomFields($company->id, $data['entity_type'], (int) $data['entity_id'], [
                $data['field_key'] => $data['field_value'] ?? '',
            ]);

            return back()->with('flash', "Saved custom field {$data['field_key']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function dispatchWebhook(Request $request, TenantContext $ctx, IntegrationBackupMigrationService $int): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'event_name' => ['required', 'string', 'max:64'],
        ]);

        $deliveries = $int->dispatchWebhookEvent(
            companyId: $company->id,
            eventName: $data['event_name'],
            payload: ['company_id' => $company->id, 'triggered_by' => $this->actorEmail($request), 'at' => now()->toIso8601String()],
            sendHttp: false,
        );

        return back()->with('flash', 'Dispatched '.count($deliveries)." test webhook delivery record(s) for {$data['event_name']}.");
    }

    public function decryptBackup(Request $request, int $backupId, TenantContext $ctx, IntegrationBackupMigrationService $int): JsonResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $passphrase = (string) $request->input('passphrase', '');

        try {
            $raw = $int->decryptBackupPayload($company->id, $backupId, $passphrase);

            return response()->json(['data' => ['preview' => mb_substr($raw, 0, 2000), 'size_bytes' => strlen($raw)]]);
        } catch (AccountingException|\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function portalOverview(string $token, RecurringAndPortalService $portal): Response
    {
        try {
            $overview = $portal->getPortalOverview($token);

            return Inertia::render('Portal/PartyPortal', [
                'token' => $token,
                'portalData' => $overview,
                'error' => null,
            ]);
        } catch (AccountingException|\Throwable $e) {
            return Inertia::render('Portal/PartyPortal', [
                'token' => $token,
                'portalData' => null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function portalRespondQuote(Request $request, string $token, int $quoteId, RecurringAndPortalService $portal): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:ACCEPTED,REJECTED']]);

        try {
            $doc = $portal->respondToQuote($token, $quoteId, $data['decision']);

            return back()->with('flash', "Quote {$doc->doc_no} marked {$doc->portal_status}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['portal' => $e->getMessage()]);
        }
    }

    public function paymentLinkShow(string $token): Response
    {
        $upi = UpiPaymentRequest::query()
            ->where('payment_link_token', $token)
            ->with('party')
            ->firstOrFail();

        $company = Company::query()->find($upi->company_id);

        return Inertia::render('Portal/UpiPayLink', [
            'upiRequest' => $upi,
            'companyName' => $company?->name ?? 'LedgerCraft Merchant',
        ]);
    }
}
