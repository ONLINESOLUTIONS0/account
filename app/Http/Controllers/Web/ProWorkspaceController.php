<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Models\Budget;
use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Accounting\Models\LedgerEntry;
use App\Domains\Accounting\Models\RevenueSchedule;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Assets\Models\FixedAssetCategory;
use App\Domains\Assets\Services\DepreciationService;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Models\BankStatementMapper;
use App\Domains\Banking\Models\ChequeBook;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\MultiCurrencyService;
use App\Domains\Consolidation\Models\CompanyGroup;
use App\Domains\Consolidation\Services\ConsolidationService;
use App\Domains\Governance\Models\ApprovalRequest;
use App\Domains\Governance\Models\AuditLog;
use App\Domains\Governance\Models\BackupDestination;
use App\Domains\Governance\Models\CustomFieldDefinition;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Models\DocumentAttachment;
use App\Domains\Governance\Models\DpdpErasureRequest;
use App\Domains\Governance\Models\PrintTemplate;
use App\Domains\Governance\Models\RbacRole;
use App\Domains\Governance\Models\RbacUserRole;
use App\Domains\Governance\Models\WebhookEndpoint;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Integrations\Models\AaConsent;
use App\Domains\Integrations\Models\DpiSyncLog;
use App\Domains\Integrations\Models\ImsInvoiceAction;
use App\Domains\Integrations\Models\OutboundMessage;
use App\Domains\Integrations\Services\DpiAndMessagingService;
use App\Domains\Intelligence\Models\AiAnomalyAlert;
use App\Domains\Intelligence\Models\AiOcrDocument;
use App\Domains\Intelligence\Services\FinanceIntelligenceService;
use App\Domains\Inventory\Models\Bom;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\JobWorkOrder;
use App\Domains\Inventory\Models\LandedCostVoucher;
use App\Domains\Inventory\Models\MrpRun;
use App\Domains\Inventory\Models\PosInvoice;
use App\Domains\Inventory\Models\PosSession;
use App\Domains\Inventory\Models\PriceList;
use App\Domains\Inventory\Models\SalesRoute;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Models\TradeScheme;
use App\Domains\Inventory\Models\Unit;
use App\Domains\Inventory\Models\UnitConversion;
use App\Domains\Inventory\Models\WarehouseBin;
use App\Domains\Inventory\Models\WorkCentre;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Models\RecurringTemplate;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Taxation\Models\EinvoiceRecord;
use App\Domains\Taxation\Models\EwayBill;
use App\Domains\Taxation\Models\Gstr2bEntry;
use App\Domains\Taxation\Models\GstRateSlab;
use App\Domains\Taxation\Models\TdsLowerCertificate;
use App\Domains\Taxation\Models\TdsSection;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Http\Controllers\Controller;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Modular Pro ERP Workspace Controller: loads only the requested section's slice
 * (eliminating the 3.5s eager monolith load) plus the dedicated Offline-First POS PWA counter.
 */
final class ProWorkspaceController extends Controller
{
    public const VALID_SECTIONS = [
        'overview', 'parties', 'documents', 'aging', 'inventory',
        'manufacturing', 'distribution', 'intelligence', 'consolidation',
        'tax', 'banking', 'assets', 'payroll', 'enterprise',
        'voucher', 'daybook', 'recurring', 'budgets', 'trial', 'pnl', 'bs', 'coa', 'audit',
    ];

    public function show(
        Request $request,
        TenantContext $ctx,
        FinancialReportService $reports,
        AuditLogService $audit,
        BillSettlementService $settlements,
        InventoryService $inventory,
        GstReturnService $gst,
        TdsTcsService $tds,
        BankAccountAndStatementService $banking,
        BankReconciliationService $brs,
        MultiCurrencyService $fx,
        DepreciationService $depreciation,
        PayrollRunService $payroll,
        RbacAndApprovalService $rbac,
        IntegrationBackupMigrationService $integrations,
        FinanceIntelligenceService $intelligence,
        ConsolidationService $consolidation,
        DpiAndMessagingService $dpi,
        string $section = 'overview',
    ): Response {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $activeSection = in_array($section, self::VALID_SECTIONS, true) ? $section : 'overview';

        $props = [
            'activeSection' => $activeSection,
            'company' => $company,
            'activeBranch' => $branch,
            'activeFy' => $fy,
            'branches' => $company->branches,
        ];

        // Core lightweight lookups needed across keyboard palette / forms (loaded on all Pro sections so Alt+C / F4–F9 never go stale)
        $props['accounts'] = Account::query()->where('company_id', $company->id)->with('group')->orderBy('code')->get();
        $props['groups'] = AccountGroup::query()->where('company_id', $company->id)->orderBy('display_order')->get();

        if (in_array($activeSection, ['overview', 'voucher', 'banking', 'budgets', 'enterprise'], true)) {
            $props['costCentres'] = CostCentre::query()->where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get();
        }

        if (in_array($activeSection, ['overview', 'parties', 'documents', 'aging', 'banking', 'tax', 'distribution', 'recurring', 'manufacturing'], true)) {
            $props['parties'] = Party::query()->where('company_id', $company->id)->with('account')->orderBy('code')->get();
        }

        if (in_array($activeSection, ['overview', 'documents', 'tax', 'intelligence', 'enterprise', 'assets'], true)) {
            $props['documents'] = CommercialDocument::query()
                ->where('company_id', $company->id)
                ->with(['party', 'lines'])
                ->orderByDesc('doc_date')
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        if (in_array($activeSection, ['overview', 'documents'], true)) {
            if ($activeSection === 'documents') {
                $props['assetCategories'] = FixedAssetCategory::query()->where('company_id', $company->id)->orderBy('code')->get();
                $props['udfs'] = CustomFieldDefinition::query()->where('company_id', $company->id)->orderBy('display_order')->get();
                $props['attachments'] = DocumentAttachment::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
            }
            $props['bankAccounts'] = $banking->listBankAccounts($company->id);
        }

        $closingStockMinor = null;
        if (in_array($activeSection, ['overview', 'inventory', 'manufacturing', 'pnl', 'bs', 'enterprise'], true)) {
            $stockSummary = $inventory->getStockSummary($company->id);
            $closingStockMinor = $stockSummary['total_valuation_minor'];
            if (in_array($activeSection, ['overview', 'inventory', 'manufacturing', 'distribution', 'consolidation'], true)) {
                $props['units'] = Unit::query()->where('company_id', $company->id)->orderBy('code')->get();
                $props['godowns'] = Godown::query()->where('company_id', $company->id)->orderBy('code')->get();
                $props['items'] = Item::query()->where('company_id', $company->id)->with('baseUnit')->orderBy('sku')->get();
                $props['stockSummary'] = $stockSummary;
                $props['stockAgeing'] = $inventory->getStockAgeing($company->id);
                $props['reorderAlerts'] = $inventory->getReorderAlerts($company->id);
                $props['expiryAlerts'] = $inventory->getBatchExpiryAlerts($company->id);
            }
        } elseif (in_array($activeSection, ['distribution', 'consolidation', 'documents'], true)) {
            $props['godowns'] = Godown::query()->where('company_id', $company->id)->orderBy('code')->get();
            $props['items'] = Item::query()->where('company_id', $company->id)->with('baseUnit')->orderBy('sku')->get();
        }

        if ($activeSection === 'inventory') {
            $props['unitConversions'] = UnitConversion::query()->where('company_id', $company->id)->orderBy('id')->get();
            $props['priceLists'] = PriceList::query()->where('company_id', $company->id)->with('items')->orderBy('code')->get();
        }

        if ($activeSection === 'manufacturing') {
            $props['boms'] = Bom::query()->where('company_id', $company->id)->with(['finishedItem', 'components'])->orderBy('code')->get();
            $props['jobWorkOrders'] = JobWorkOrder::query()->where('company_id', $company->id)->with('materials')->orderByDesc('id')->limit(30)->get();
            $props['workCentres'] = WorkCentre::query()->where('company_id', $company->id)->orderBy('code')->get();
            $props['mrpRuns'] = MrpRun::query()->where('company_id', $company->id)->orderByDesc('id')->limit(10)->get();
        }

        if (in_array($activeSection, ['overview', 'trial', 'pnl', 'bs', 'voucher'], true)) {
            $props['trialBalance'] = $reports->getTrialBalance($company->id, $fy->id);
        }

        if (in_array($activeSection, ['overview', 'pnl', 'bs'], true)) {
            $stockVal = $closingStockMinor ?? 0;
            $props['profitAndLoss'] = $reports->getProfitAndLoss($company->id, $fy->id, closingStockMinor: $stockVal);
            $props['balanceSheet'] = $reports->getBalanceSheet($company->id, $fy->id, closingStockMinor: $stockVal);
            $props['cashFlow'] = $reports->getCashFlowIndirect($company->id, $fy->id, closingStockMinor: $stockVal);
            $props['cashFlowDirect'] = $reports->getCashFlowDirect($company->id, $fy->id);
            $props['fundsFlow'] = $reports->getFundsFlowStatement($company->id, $fy->id, closingStockMinor: $stockVal);
            $props['ratios'] = $reports->getRatioAnalysis($company->id, $fy->id, closingStockMinor: $stockVal);
            $otherFy = $company->financialYears->firstWhere('id', '!=', $fy->id);
            $props['comparativePnl'] = $otherFy ? $reports->getComparativeProfitAndLoss($company->id, $fy->id, $otherFy->id, $stockVal, $stockVal) : null;
        }

        if (in_array($activeSection, ['overview', 'daybook', 'voucher'], true)) {
            $props['dayBook'] = $reports->getDayBook($company->id, $fy->id);
        }

        if ($activeSection === 'recurring') {
            $props['recurringTemplates'] = RecurringTemplate::query()->where('company_id', $company->id)->orderByDesc('id')->get();
        }

        if ($activeSection === 'budgets') {
            $budgets = Budget::query()->where('company_id', $company->id)->where('financial_year_id', $fy->id)->with('lines')->orderBy('code')->get();
            $props['budgets'] = $budgets;
            $props['budgetVariances'] = $budgets->map(fn ($b) => $reports->getBudgetVariance($company->id, $b->id))->values();
        }

        if (in_array($activeSection, ['overview', 'aging'], true)) {
            $props['arAging'] = $settlements->getAgingReport($company->id, 'CUSTOMER');
            $props['apAging'] = $settlements->getAgingReport($company->id, 'VENDOR');
            $props['msmeCompliance'] = $settlements->getMsmePayablesCompliance($company->id);
            if ($activeSection === 'aging') {
                $props['salesmanSummary'] = $settlements->getSalesmanRouteSummary($company->id, $fy->id);
            }
        }

        if ($activeSection === 'tax') {
            $fyStart = $fy->start_date->format('Y-m-d');
            $fyEnd = $fy->end_date->format('Y-m-d');
            $defaultPeriod = $fy->start_date->format('mY');
            $returnPeriod = preg_replace('/[^0-9]/', '', (string) $request->query('return_period', $defaultPeriod)) ?: $defaultPeriod;
            $quarterInput = strtoupper(trim((string) $request->query('quarter', 'Q1')));
            $quarter = in_array($quarterInput, ['Q1', 'Q2', 'Q3', 'Q4'], true) ? $quarterInput : 'Q1';
            $fromDate = (string) ($request->query('from_date') ?: $fyStart);
            $toDate = (string) ($request->query('to_date') ?: $fyEnd);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
                $fromDate = $fyStart;
            }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
                $toDate = $fyEnd;
            }
            $props['taxFilters'] = [
                'return_period' => $returnPeriod,
                'quarter' => $quarter,
                'from_date' => $fromDate,
                'to_date' => $toDate,
            ];
            $props['gstr1'] = $gst->generateGstr1($company->id, $branch->id, $fromDate, $toDate, $returnPeriod);
            $props['gstr3b'] = $gst->generateGstr3b($company->id, $branch->id, $fromDate, $toDate, $returnPeriod);
            $props['gstr2bEntries'] = Gstr2bEntry::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
            $props['einvoices'] = EinvoiceRecord::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
            $props['ewayBills'] = EwayBill::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
            $props['form26q'] = $tds->generateForm26qSummary($company->id, $fy->id, $quarter);
            $props['clause44'] = $tds->getTaxAuditClause44Report($company->id, $fy->id);
            $props['tdsSections'] = TdsSection::query()->where('company_id', $company->id)->where('is_active', true)->orderBy('section_code')->get();
            $props['tdsLowerCerts'] = TdsLowerCertificate::query()->where('company_id', $company->id)->orderByDesc('id')->get();
            $props['gstRateSlabs'] = GstRateSlab::query()->where('company_id', $company->id)->orderBy('hsn_sac')->get();
            $props['compositionTax'] = $gst->calculateCompositionTax($company->id, $branch->id, $fromDate, $toDate);
            $props['bankAccounts'] = $banking->listBankAccounts($company->id);
            $props['imsActions'] = ImsInvoiceAction::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
            $props['imsRiskAlerts'] = $dpi->getImsCutoffRiskAlerts($company->id, date('Y-m-d'));
            $props['dpiSyncLogs'] = DpiSyncLog::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
            $props['outboundMessages'] = OutboundMessage::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get();
        }

        if ($activeSection === 'banking') {
            $bankAccounts = $banking->listBankAccounts($company->id);
            $requestedBankId = (int) $request->query('bank_account_id', 0);
            $selectedBank = collect($bankAccounts)->firstWhere('id', $requestedBankId) ?? ($bankAccounts[0] ?? null);
            $primaryBankId = $selectedBank['id'] ?? null;
            $props['bankAccounts'] = $bankAccounts;
            $props['selectedBankAccountId'] = $primaryBankId;
            $props['brsReport'] = $primaryBankId ? $brs->getBrsReport($company->id, (int) $primaryBankId) : null;
            $props['bankStatementLines'] = $primaryBankId
                ? BankStatementLine::query()->where('bank_account_id', $primaryBankId)->orderByDesc('txn_date')->orderByDesc('id')->limit(50)->get()
                : [];
            $props['recentLedgerEntries'] = ($selectedBank && ! empty($selectedBank['account_id']))
                ? LedgerEntry::query()
                    ->where('ledger_entries.company_id', $company->id)
                    ->where('ledger_entries.account_id', (int) $selectedBank['account_id'])
                    ->whereNotIn('ledger_entries.id', BankStatementLine::query()
                        ->where('company_id', $company->id)
                        ->whereNotNull('matched_ledger_entry_id')
                        ->select('matched_ledger_entry_id'))
                    ->join('vouchers', 'vouchers.id', '=', 'ledger_entries.voucher_id')
                    ->where('vouchers.status', 'POSTED')
                    ->orderByDesc('vouchers.voucher_date')
                    ->orderByDesc('ledger_entries.id')
                    ->limit(50)
                    ->get([
                        'ledger_entries.id',
                        'ledger_entries.account_id',
                        'ledger_entries.entry_type',
                        'ledger_entries.base_amount_minor',
                        'vouchers.voucher_no',
                        'vouchers.voucher_date',
                    ])
                : [];
            $props['bankMappers'] = BankStatementMapper::query()->where('company_id', $company->id)->orderBy('id')->get();
            $props['chequeBooks'] = ChequeBook::query()->where('company_id', $company->id)->orderBy('id')->get();
            $props['cheques'] = ChequeInstrument::query()->where('company_id', $company->id)->with(['bankAccount', 'party'])->orderByDesc('cheque_date')->limit(25)->get();
            $props['upiRequests'] = UpiPaymentRequest::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
            $props['fxSummary'] = $fx->getFxSummaryReport($company->id);
            $props['aaConsents'] = AaConsent::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get();
        }

        if (in_array($activeSection, ['distribution', 'consolidation'], true)) {
            $props['stockLots'] = StockCostLot::query()
                ->where('company_id', $company->id)
                ->where('is_exhausted', false)
                ->orderByDesc('id')
                ->limit(50)
                ->get();
        }

        if ($activeSection === 'distribution') {
            $props['warehouseBins'] = WarehouseBin::query()->where('company_id', $company->id)->orderBy('rack_code')->get();
            $props['tradeSchemes'] = TradeScheme::query()->where('company_id', $company->id)->orderByDesc('id')->get();
            $props['salesRoutes'] = SalesRoute::query()->where('company_id', $company->id)->orderBy('route_code')->get();
        }

        if ($activeSection === 'intelligence') {
            $props['aiOcrDocuments'] = AiOcrDocument::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
            $props['aiAnomalyAlerts'] = AiAnomalyAlert::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
            $props['cashForecast'] = $intelligence->forecastCashFlow13Weeks($company->id);
            $props['bankAccounts'] = $banking->listBankAccounts($company->id);
            $props['imsActions'] = ImsInvoiceAction::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
            $props['imsRiskAlerts'] = $dpi->getImsCutoffRiskAlerts($company->id, date('Y-m-d'));
            $props['dpiSyncLogs'] = DpiSyncLog::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
            $props['aaConsents'] = AaConsent::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get();
            $props['outboundMessages'] = OutboundMessage::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get();
        }

        if ($activeSection === 'consolidation') {
            $groupsList = CompanyGroup::query()
                ->whereHas('members', fn ($q) => $q->where('company_id', $company->id))
                ->with('members.company')
                ->orderBy('id')
                ->get();
            $requestedGroupId = (int) $request->query('group_id', 0);
            $selectedGroup = $groupsList->firstWhere('id', $requestedGroupId) ?? $groupsList->first();
            $props['allCompanies'] = $resolved['companies']->map(fn ($c) => ['id' => $c->id, 'code' => $c->code, 'name' => $c->name])->values();
            $props['companyGroups'] = $groupsList;
            $props['selectedGroupId'] = $selectedGroup?->id;
            $props['consolidatedReport'] = $selectedGroup
                ? $consolidation->getConsolidatedStatements((int) $selectedGroup->id, $fy->code)
                : null;
            $props['revenueSchedules'] = RevenueSchedule::query()->where('company_id', $company->id)->with('lines')->orderByDesc('id')->limit(15)->get();
            $props['landedCostVouchers'] = LandedCostVoucher::query()->where('company_id', $company->id)->with('items')->orderByDesc('id')->limit(15)->get();
            $props['workCentres'] = WorkCentre::query()->where('company_id', $company->id)->orderBy('code')->get();
            $props['mrpRuns'] = MrpRun::query()->where('company_id', $company->id)->orderByDesc('id')->limit(10)->get();
        }

        if ($activeSection === 'assets') {
            $props['assetRegister'] = $depreciation->getAssetRegisterReport($company->id, $fy->id);
            $props['itDepSchedule'] = $depreciation->runIncomeTaxDepreciationSchedule($company->id, $fy->id, 'web_preview');
            $props['documents'] = CommercialDocument::query()->where('company_id', $company->id)->where('doc_type', 'PURCHASE_BILL')->orderByDesc('id')->limit(30)->get();
        }

        if ($activeSection === 'payroll') {
            $props['payrollSummary'] = $payroll->getPayrollSummaryReport($company->id);
            $props['bankAccounts'] = $banking->listBankAccounts($company->id);
        }

        if (in_array($activeSection, ['overview', 'audit', 'enterprise'], true)) {
            $props['auditVerification'] = $audit->verifyChain($company->id);
        }

        if ($activeSection === 'overview') {
            $props['pendingPoCount'] = CommercialDocument::query()
                ->where('company_id', $company->id)
                ->where('doc_type', 'PURCHASE_ORDER')
                ->whereIn('status', ['OPEN', 'PARTIALLY_CONVERTED'])
                ->count();
            $props['todayPosCount'] = PosInvoice::query()
                ->where('company_id', $company->id)
                ->where('bill_date', date('Y-m-d'))
                ->where('status', 'COMPLETED')
                ->count();
        }

        if ($activeSection === 'audit' || $activeSection === 'enterprise') {
            $props['auditLogs'] = AuditLog::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
            $props['auditDiffs'] = $rbac->getAuditLogDiffs($company->id, 25);
        }

        if ($activeSection === 'enterprise') {
            $stockVal = $closingStockMinor ?? 0;
            $props['enterpriseSummary'] = [
                'roles' => RbacRole::query()->where('company_id', $company->id)->orderBy('id')->get(),
                'user_roles' => RbacUserRole::query()->where('company_id', $company->id)->with('role')->get(),
                'approval_requests' => ApprovalRequest::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get(),
                'udfs' => CustomFieldDefinition::query()->where('company_id', $company->id)->orderBy('display_order')->get(),
                'print_templates' => PrintTemplate::query()->where('company_id', $company->id)->orderBy('id')->get(),
                'webhooks' => WebhookEndpoint::query()->where('company_id', $company->id)->orderBy('id')->get(),
                'backup_providers' => $integrations->getSupportedBackupProviders(),
                'backup_destinations' => BackupDestination::query()->where('company_id', $company->id)->orderBy('id')->get(),
                'backups' => DatabaseBackup::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get(),
                'dpdp_requests' => DpdpErasureRequest::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get(),
                'attachments' => DocumentAttachment::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get(),
                'financial_years' => $company->financialYears,
                'vouchers' => Voucher::query()->where('company_id', $company->id)->orderByDesc('id')->limit(30)->get(),
                'cash_flow_direct' => $reports->getCashFlowDirect($company->id, $fy->id),
                'funds_flow' => $reports->getFundsFlowStatement($company->id, $fy->id, closingStockMinor: $stockVal),
            ];
        }

        return Inertia::render('Pro/Workspace', $props);
    }

    public function pos(Request $request, TenantContext $ctx, InventoryService $inventory): Response
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $businessCategory = $company->resolvedBusinessCategory();
        $posSettings = $company->resolvedPosSettings();
        $showShiftTotals = (bool) ($posSettings['show_shift_totals_on_pos'] ?? false);

        $posSession = PosSession::query()
            ->where('company_id', $company->id)
            ->where('status', 'OPEN')
            ->latest('id')
            ->first();

        // Hide opening float / cash / UPI / card / expected drawer cash from salesperson screen by default
        $posSessionPayload = $posSession ? ($showShiftTotals ? $posSession : [
            'id' => $posSession->id,
            'company_id' => $posSession->company_id,
            'branch_id' => $posSession->branch_id,
            'godown_id' => $posSession->godown_id,
            'counter_code' => $posSession->counter_code,
            'cashier_name' => $posSession->cashier_name,
            'status' => $posSession->status,
            'opened_at' => $posSession->opened_at,
        ]) : null;

        $stockMap = collect($inventory->getStockSummary($company->id)['items'] ?? [])
            ->keyBy('item_id');

        $catalog = Item::query()
            ->where('company_id', $company->id)
            ->with('baseUnit')
            ->orderBy('name')
            ->get()
            ->map(function ($item) use ($stockMap) {
                $summary = $stockMap->get($item->id);

                return [
                    'id' => $item->id,
                    'sku' => $item->sku,
                    'barcode' => $item->barcode,
                    'hsn_sac' => $item->hsn_sac,
                    'name' => $item->name,
                    'category' => $item->category,
                    'unit' => $item->baseUnit?->code ?? 'PCS',
                    'gst_rate_bps' => $item->gst_rate_bps,
                    'selling_price_minor' => $item->selling_price_minor,
                    'allow_negative_stock' => (bool) $item->allow_negative_stock,
                    'track_batches' => (bool) $item->track_batches,
                    'track_expiry' => (bool) $item->track_expiry,
                    'track_serials' => (bool) $item->track_serials,
                    'attributes' => $item->attributes_json ?? [],
                    'stock_qty' => $summary['qty_on_hand'] ?? '0',
                ];
            })
            ->values();

        $catalogById = $catalog->keyBy('id');

        $pendingPurchaseOrders = CommercialDocument::query()
            ->where('company_id', $company->id)
            ->where(fn ($q) => $q->where('branch_id', $branch->id)->orWhereNull('branch_id'))
            ->where('doc_type', 'PURCHASE_ORDER')
            ->whereIn('status', ['OPEN', 'PARTIALLY_CONVERTED'])
            ->with(['party:id,name', 'lines' => fn ($q) => $q->orderBy('line_no')])
            ->orderByDesc('doc_date')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(function (CommercialDocument $po) use ($catalogById): array {
                $lines = $po->lines->map(function ($l) use ($catalogById): array {
                    $ordered = (float) $l->quantity;
                    $received = (float) ($l->converted_quantity ?? 0);
                    $remaining = max(0, round($ordered - $received, 4));
                    $catItem = $l->item_id ? $catalogById->get((int) $l->item_id) : null;

                    return [
                        'id' => $l->id,
                        'line_no' => $l->line_no,
                        'item_id' => $l->item_id,
                        'item_code' => $l->item_code,
                        'description' => $l->description,
                        'unit_name' => $l->unit_name ?: ($catItem['unit'] ?? 'PCS'),
                        'ordered_qty' => $ordered,
                        'received_qty' => $received,
                        'remaining_qty' => $remaining,
                        'track_batches' => (bool) ($catItem['track_batches'] ?? false),
                        'track_expiry' => (bool) ($catItem['track_expiry'] ?? false),
                        'track_serials' => (bool) ($catItem['track_serials'] ?? false),
                    ];
                })->filter(fn (array $l): bool => $l['remaining_qty'] > 0)->values();

                return [
                    'id' => $po->id,
                    'doc_no' => $po->doc_no,
                    'doc_date' => $po->doc_date?->format('Y-m-d') ?? (string) $po->doc_date,
                    'status' => $po->status,
                    'party_id' => $po->party_id,
                    'party_name' => $po->party?->name ?? 'Supplier',
                    'notes' => $po->notes,
                    'lines' => $lines,
                ];
            })
            ->filter(fn (array $po): bool => count($po['lines']) > 0)
            ->values();

        return Inertia::render('Pos/OfflinePos', [
            'company' => $company,
            'activeBranch' => $branch,
            'activeFy' => $fy,
            'businessCategory' => $businessCategory,
            'businessCategories' => \App\Domains\Organization\Support\BusinessCategories::catalog(),
            'posSettings' => $posSettings,
            'posSession' => $posSessionPayload,
            'lastClosedSession' => $showShiftTotals
                ? PosSession::query()->where('company_id', $company->id)->where('status', 'CLOSED')->latest('closed_at')->first()
                : null,
            'posInvoices' => PosInvoice::query()->where('company_id', $company->id)->latest('id')->limit(25)->get(),
            'pendingPurchaseOrders' => $pendingPurchaseOrders,
            'vendors' => Party::query()->where('company_id', $company->id)->whereIn('party_type', ['VENDOR', 'BOTH'])->orderBy('name')->get(['id', 'name', 'phone']),
            'godowns' => Godown::query()->where('company_id', $company->id)->orderByDesc('is_default')->get(['id', 'code', 'name']),
            'priceLists' => PriceList::query()->where('company_id', $company->id)->where('is_active', true)->with('items')->orderBy('code')->get(),
            'bankAccounts' => BankAccount::query()->where('company_id', $company->id)->whereNotNull('upi_vpa')->orderBy('id')->get(['id', 'bank_name', 'upi_vpa', 'upi_merchant_name', 'upi_merchant_code']),
            'catalog' => $catalog,
            'parties' => Party::query()->where('company_id', $company->id)->whereIn('party_type', ['CUSTOMER', 'BOTH'])->orderBy('name')->get(['id', 'name', 'phone', 'gstin']),
            'defaultDate' => date('Y-m-d'),
        ]);
    }
}
