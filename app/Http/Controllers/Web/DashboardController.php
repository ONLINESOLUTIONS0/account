<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Assets\Services\DepreciationService;
use App\Domains\Assets\Services\FixedAssetService;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Models\BankStatementMapper;
use App\Domains\Banking\Models\ChequeBook;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Banking\Services\MultiCurrencyService;
use App\Domains\Governance\Models\ApprovalRequest;
use App\Domains\Governance\Models\AuditLog;
use App\Domains\Governance\Models\BackupDestination;
use App\Domains\Governance\Models\CustomFieldDefinition;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Models\PrintTemplate;
use App\Domains\Governance\Models\RbacRole;
use App\Domains\Governance\Models\RbacUserRole;
use App\Domains\Governance\Models\WebhookEndpoint;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Governance\Services\DpdpComplianceService;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Governance\Services\UdfAttachmentPrintService;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\PosInvoice;
use App\Domains\Inventory\Models\PosSession;
use App\Domains\Inventory\Models\Unit;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Taxation\Models\EinvoiceRecord;
use App\Domains\Taxation\Models\Gstr2bEntry;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Http\Controllers\Controller;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(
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
    ): Response {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403, 'No active company access found.');

        $accounts = Account::query()
            ->where('company_id', $company->id)
            ->with('group')
            ->orderBy('code')
            ->get();

        $groups = AccountGroup::query()
            ->where('company_id', $company->id)
            ->orderBy('display_order')
            ->get();

        $parties = Party::query()
            ->where('company_id', $company->id)
            ->with('account')
            ->orderBy('code')
            ->get();

        $documents = CommercialDocument::query()
            ->where('company_id', $company->id)
            ->with(['party', 'lines'])
            ->orderByDesc('doc_date')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $auditLogs = AuditLog::query()
            ->where('company_id', $company->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $units = Unit::query()->where('company_id', $company->id)->orderBy('code')->get();
        $godowns = Godown::query()->where('company_id', $company->id)->orderBy('code')->get();
        $items = Item::query()->where('company_id', $company->id)->with('baseUnit')->orderBy('sku')->get();
        $stockSummary = $inventory->getStockSummary($company->id);
        $closingStockMinor = $stockSummary['total_valuation_minor'];
        $posSession = PosSession::query()->where('company_id', $company->id)->where('status', 'OPEN')->latest('id')->first();
        $posInvoices = PosInvoice::query()->where('company_id', $company->id)->latest('id')->limit(20)->get();
        $fyStart = $fy->start_date->format('Y-m-d');
        $fyEnd = $fy->end_date->format('Y-m-d');
        $gstr1 = $gst->generateGstr1($company->id, $branch->id, $fyStart, $fyEnd, '042026');
        $gstr3b = $gst->generateGstr3b($company->id, $branch->id, $fyStart, $fyEnd, '042026');
        $gstr2bEntries = Gstr2bEntry::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
        $einvoices = EinvoiceRecord::query()->where('company_id', $company->id)->orderByDesc('id')->limit(25)->get();
        $form26q = $tds->generateForm26qSummary($company->id, $fy->id, 'Q1');
        $clause44 = $tds->getTaxAuditClause44Report($company->id, $fy->id);

        $bankAccounts = $banking->listBankAccounts($company->id);
        $primaryBankId = $bankAccounts[0]['id'] ?? null;
        $brsReport = $primaryBankId ? $brs->getBrsReport($company->id, (int) $primaryBankId) : null;
        $bankStatementLines = $primaryBankId
            ? BankStatementLine::query()->where('bank_account_id', $primaryBankId)->orderByDesc('txn_date')->orderByDesc('id')->limit(30)->get()
            : collect();
        $bankMappers = BankStatementMapper::query()->where('company_id', $company->id)->orderBy('id')->get();
        $chequeBooks = ChequeBook::query()->where('company_id', $company->id)->orderBy('id')->get();
        $cheques = ChequeInstrument::query()->where('company_id', $company->id)->with(['bankAccount', 'party'])->orderByDesc('cheque_date')->limit(25)->get();
        $upiRequests = UpiPaymentRequest::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get();
        $fxSummary = $fx->getFxSummaryReport($company->id);
        $assetRegister = $depreciation->getAssetRegisterReport($company->id, $fy->id);
        $itDepPreview = $depreciation->runIncomeTaxDepreciationSchedule($company->id, $fy->id, 'web_preview');
        $payrollSummary = $payroll->getPayrollSummaryReport($company->id);

        $enterpriseSummary = [
            'roles' => RbacRole::query()->where('company_id', $company->id)->orderBy('id')->get(),
            'user_roles' => RbacUserRole::query()->where('company_id', $company->id)->with('role')->get(),
            'approval_requests' => ApprovalRequest::query()->where('company_id', $company->id)->orderByDesc('id')->limit(20)->get(),
            'udfs' => CustomFieldDefinition::query()->where('company_id', $company->id)->orderBy('display_order')->get(),
            'print_templates' => PrintTemplate::query()->where('company_id', $company->id)->orderBy('id')->get(),
            'webhooks' => WebhookEndpoint::query()->where('company_id', $company->id)->orderBy('id')->get(),
            'backup_providers' => $integrations->getSupportedBackupProviders(),
            'backup_destinations' => BackupDestination::query()->where('company_id', $company->id)->orderBy('id')->get(),
            'backups' => DatabaseBackup::query()->where('company_id', $company->id)->orderByDesc('id')->limit(15)->get(),
            'cash_flow_direct' => $reports->getCashFlowDirect($company->id, $fy->id),
            'funds_flow' => $reports->getFundsFlowStatement($company->id, $fy->id, closingStockMinor: $closingStockMinor),
        ];
        $auditDiffs = $rbac->getAuditLogDiffs($company->id, 25);

        return Inertia::render('Dashboard', [
            'company' => $company,
            'activeBranch' => $branch,
            'activeFy' => $fy,
            'accounts' => $accounts,
            'groups' => $groups,
            'parties' => $parties,
            'documents' => $documents,
            'units' => $units,
            'godowns' => $godowns,
            'items' => $items,
            'stockSummary' => $stockSummary,
            'stockAgeing' => $inventory->getStockAgeing($company->id),
            'reorderAlerts' => $inventory->getReorderAlerts($company->id),
            'expiryAlerts' => $inventory->getBatchExpiryAlerts($company->id),
            'posSession' => $posSession,
            'posInvoices' => $posInvoices,
            'gstr1' => $gstr1,
            'gstr3b' => $gstr3b,
            'gstr2bEntries' => $gstr2bEntries,
            'einvoices' => $einvoices,
            'form26q' => $form26q,
            'clause44' => $clause44,
            'bankAccounts' => $bankAccounts,
            'bankMappers' => $bankMappers,
            'bankStatementLines' => $bankStatementLines,
            'brsReport' => $brsReport,
            'chequeBooks' => $chequeBooks,
            'cheques' => $cheques,
            'upiRequests' => $upiRequests,
            'fxSummary' => $fxSummary,
            'assetRegister' => $assetRegister,
            'itDepSchedule' => $itDepPreview,
            'payrollSummary' => $payrollSummary,
            'enterpriseSummary' => $enterpriseSummary,
            'auditDiffs' => $auditDiffs,
            'arAging' => $settlements->getAgingReport($company->id, 'CUSTOMER'),
            'apAging' => $settlements->getAgingReport($company->id, 'VENDOR'),
            'msmeCompliance' => $settlements->getMsmePayablesCompliance($company->id),
            'trialBalance' => $reports->getTrialBalance($company->id, $fy->id),
            'profitAndLoss' => $reports->getProfitAndLoss($company->id, $fy->id, closingStockMinor: $closingStockMinor),
            'balanceSheet' => $reports->getBalanceSheet($company->id, $fy->id, closingStockMinor: $closingStockMinor),
            'cashFlow' => $reports->getCashFlowIndirect($company->id, $fy->id, closingStockMinor: $closingStockMinor),
            'ratios' => $reports->getRatioAnalysis($company->id, $fy->id, closingStockMinor: $closingStockMinor),
            'dayBook' => $reports->getDayBook($company->id, $fy->id),
            'auditVerification' => $audit->verifyChain($company->id),
            'auditLogs' => $auditLogs,
        ]);
    }

    public function storeVoucher(Request $request, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'voucher_type' => ['required', 'string', 'in:'.implode(',', LedgerService::VALID_VOUCHER_TYPES)],
            'voucher_date' => ['required', 'date_format:Y-m-d'],
            'narration' => ['nullable', 'string'],
            'reference_no' => ['nullable', 'string', 'max:64'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.entry_type' => ['required', 'in:DR,CR'],
            'lines.*.amount' => ['required', 'string'],
            'lines.*.cost_centre_id' => ['nullable', 'integer'],
        ]);

        try {
            $lines = array_map(
                fn (array $l) => new VoucherLineData(
                    accountId: (int) $l['account_id'],
                    entryType: $l['entry_type'],
                    amountMinor: Money::toMinor($l['amount']),
                    costCentreId: ! empty($l['cost_centre_id']) ? (int) $l['cost_centre_id'] : null,
                ),
                $data['lines'],
            );

            $voucher = $ledger->createVoucher(
                companyId: (int) $data['company_id'],
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                voucherType: $data['voucher_type'],
                voucherDate: $data['voucher_date'],
                lines: $lines,
                narration: $data['narration'] ?? '',
                referenceNo: $data['reference_no'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Posted {$voucher->voucher_no}");
        } catch (AccountingException $e) {
            return back()->withErrors(['voucher' => $e->getMessage()]);
        }
    }

    public function storeAccount(Request $request, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'group_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:180'],
        ]);

        try {
            $account = $ledger->createAccount(
                companyId: (int) $data['company_id'],
                groupId: (int) $data['group_id'],
                code: $data['code'],
                name: $data['name'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created ledger {$account->code} - {$account->name}");
        } catch (AccountingException $e) {
            return back()->withErrors(['account' => $e->getMessage()]);
        }
    }

    public function reverseVoucher(Request $request, int $voucherId, LedgerService $ledger): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $res = $ledger->reverseVoucher(
                companyId: (int) $data['company_id'],
                voucherId: $voucherId,
                reason: $data['reason'] ?? 'Reversed from Day Book',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Reversed via {$res['reversal_voucher']->voucher_no}");
        } catch (AccountingException $e) {
            return back()->withErrors(['voucher' => $e->getMessage()]);
        }
    }

    public function storeParty(Request $request, PartyService $parties): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'party_type' => ['required', 'in:CUSTOMER,VENDOR,BOTH'],
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:200'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'credit_limit' => ['nullable', 'string'],
            'credit_days' => ['nullable', 'integer', 'min:0'],
            'credit_control_mode' => ['nullable', 'in:NONE,WARN,BLOCK,REQUIRE_APPROVAL'],
            'is_msme' => ['nullable', 'boolean'],
            'msme_type' => ['nullable', 'in:NONE,MICRO,SMALL,MEDIUM'],
            'udyam_number' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $parties->createParty(
                companyId: (int) $data['company_id'],
                partyType: $data['party_type'],
                code: $data['code'],
                name: $data['name'],
                gstin: $data['gstin'] ?? null,
                creditLimitMinor: ! empty($data['credit_limit']) ? Money::toMinor($data['credit_limit']) : 0,
                creditDays: (int) ($data['credit_days'] ?? 0),
                creditControlMode: $data['credit_control_mode'] ?? 'WARN',
                isMsme: (bool) ($data['is_msme'] ?? false),
                msmeType: $data['msme_type'] ?? 'NONE',
                udyamNumber: $data['udyam_number'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Created party {$data['name']}");
        } catch (AccountingException $e) {
            return back()->withErrors(['party' => $e->getMessage()]);
        }
    }

    public function storeDocument(
        Request $request,
        CommercialPipelineService $pipeline,
        RbacAndApprovalService $rbac,
    ): RedirectResponse {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'doc_type' => ['required', 'string'],
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required_without:lines', 'nullable', 'string', 'max:300'],
            'quantity' => ['required_without:lines', 'nullable', 'string'],
            'unit_price' => ['required_without:lines', 'nullable', 'string'],
            'gst_rate_pct' => ['required_without:lines', 'nullable', 'string'],
            'lines' => ['nullable', 'array', 'min:1'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.godown_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required_with:lines', 'string', 'max:300'],
            'lines.*.quantity' => ['required_with:lines', 'string'],
            'lines.*.unit_price' => ['required_with:lines', 'string'],
            'lines.*.gst_rate_pct' => ['required_with:lines', 'string'],
            'lines.*.hsn_sac' => ['nullable', 'string', 'max:20'],
            'currency' => ['nullable', 'string', 'size:3'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0'],
            'notes' => ['nullable', 'string', 'max:500'],
            'credit_override' => ['nullable', 'boolean'],
            'post_immediately' => ['nullable', 'boolean'],
        ]);

        try {
            $companyId = (int) $data['company_id'];
            $defaultGodownId = Godown::query()
                ->where('company_id', $companyId)
                ->orderByDesc('is_default')
                ->value('id');

            $rawLines = ! empty($data['lines']) ? $data['lines'] : [[
                'description' => $data['description'],
                'quantity' => $data['quantity'],
                'unit_price' => $data['unit_price'],
                'gst_rate_pct' => $data['gst_rate_pct'],
            ]];
            $lines = array_map(
                function (array $line) use ($defaultGodownId): array {
                    $itemId = ! empty($line['item_id']) ? (int) $line['item_id'] : null;
                    $godownId = ! empty($line['godown_id']) ? (int) $line['godown_id'] : $defaultGodownId;

                    return [
                        'item_id' => $itemId,
                        'godown_id' => $itemId ? $godownId : null,
                        'description' => $line['description'],
                        'hsn_sac' => $line['hsn_sac'] ?? null,
                        'quantity' => $line['quantity'],
                        'unit_price_minor' => Money::toMinor((string) $line['unit_price']),
                        'gst_rate_bps' => (int) round((float) $line['gst_rate_pct'] * 100),
                    ];
                },
                $rawLines,
            );
            $actor = $this->actorEmail($request);
            $creditOverride = ! empty($data['credit_override']);
            if ($creditOverride && ! $request->user()?->is_super_admin) {
                $rbac->assertAuthorized($companyId, $actor, 'parties.override_credit', (int) $data['branch_id']);
            }

            $pipeline->createDocument(
                companyId: $companyId,
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                partyId: (int) $data['party_id'],
                docType: $data['doc_type'],
                docDate: $data['doc_date'],
                lines: $lines,
                notes: $data['notes'] ?? null,
                postImmediately: (bool) ($data['post_immediately'] ?? true),
                creditOverrideBy: $creditOverride ? $actor : null,
                currency: ! empty($data['currency']) ? strtoupper((string) $data['currency']) : null,
                exchangeRate: ! empty($data['exchange_rate']) ? (string) $data['exchange_rate'] : null,
                actor: $actor,
            );

            return back()->with('flash', "Saved {$data['doc_type']}");
        } catch (AccountingException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function convertDocument(Request $request, int $documentId, CommercialPipelineService $pipeline): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'target_doc_type' => ['required', 'string'],
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'line_quantities' => ['nullable', 'array'],
            'line_quantities.*' => ['nullable', 'numeric', 'min:0'],
            'post_immediately' => ['nullable', 'boolean'],
        ]);

        try {
            $lineQuantities = [];
            foreach (($data['line_quantities'] ?? []) as $lineId => $qty) {
                if ($qty !== null && $qty !== '') {
                    $lineQuantities[(int) $lineId] = (string) $qty;
                }
            }

            $postImmediately = $request->has('post_immediately')
                ? $request->boolean('post_immediately')
                : in_array($data['target_doc_type'], CommercialPipelineService::POSTABLE_DOCS, true);

            $pipeline->convertDocument(
                companyId: (int) $data['company_id'],
                sourceDocumentId: $documentId,
                targetDocType: $data['target_doc_type'],
                docDate: $data['doc_date'],
                lineQuantities: $lineQuantities !== [] ? $lineQuantities : null,
                postImmediately: $postImmediately,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Converted to {$data['target_doc_type']}");
        } catch (AccountingException $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function storeSettlement(Request $request, BillSettlementService $settlements): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'direction' => ['required', 'in:RECEIPT,PAYMENT'],
        ]);

        try {
            $settlements->recordPartyReceiptOrPayment(
                companyId: (int) $data['company_id'],
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                partyId: (int) $data['party_id'],
                cashOrBankAccountId: (int) $data['account_id'],
                amountMinor: Money::toMinor($data['amount']),
                settlementDate: $data['settlement_date'],
                direction: $data['direction'],
                autoAllocateFifo: true,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Settled {$data['direction']}");
        } catch (AccountingException $e) {
            return back()->withErrors(['settlement' => $e->getMessage()]);
        }
    }

    public function storeItem(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'sku' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:80'],
            'base_unit_id' => ['required', 'integer'],
            'valuation_method' => ['required', 'in:FIFO,AVCO,LIFO'],
            'selling_price' => ['required', 'string'],
            'gst_rate_pct' => ['required', 'string'],
            'reorder_level_qty' => ['nullable', 'string'],
        ]);

        try {
            $inventory->createItem(
                companyId: (int) $data['company_id'],
                sku: $data['sku'],
                name: $data['name'],
                baseUnitId: (int) $data['base_unit_id'],
                gstRateBps: (int) round((float) $data['gst_rate_pct'] * 100),
                valuationMethod: $data['valuation_method'],
                sellingPriceMinor: Money::toMinor($data['selling_price']),
                reorderLevelQty: ! empty($data['reorder_level_qty']) ? $data['reorder_level_qty'] : '0',
                actor: $this->actorEmail($request),
                category: $data['category'] ?? null,
            );

            return back()->with('flash', "Created item {$data['sku']}");
        } catch (AccountingException $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function transferStock(Request $request, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer'],
            'from_godown_id' => ['required', 'integer'],
            'to_godown_id' => ['required', 'integer'],
            'qty' => ['required', 'string'],
            'transfer_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $inventory->transferStock(
                (int) $data['company_id'],
                (int) $data['branch_id'],
                (int) $data['item_id'],
                (int) $data['from_godown_id'],
                (int) $data['to_godown_id'],
                $data['qty'],
                $data['transfer_date'],
            );

            return back()->with('flash', 'Stock transferred cleanly');
        } catch (AccountingException $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }
    }

    public function storePosBill(Request $request, PricingAndPosService $pos): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'pos_session_id' => ['required', 'integer'],
            'bill_date' => ['required', 'date_format:Y-m-d'],
            'item_id' => ['required', 'integer'],
            'quantity' => ['required', 'string'],
            'cash_amount' => ['nullable', 'string'],
            'upi_amount' => ['nullable', 'string'],
            'service_mode' => ['nullable', 'string', 'max:32'],
            'order_reference' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $payments = [];
            $cashMinor = ! empty($data['cash_amount']) ? Money::toMinor($data['cash_amount']) : 0;
            $upiMinor = ! empty($data['upi_amount']) ? Money::toMinor($data['upi_amount']) : 0;
            if ($cashMinor > 0) {
                $payments[] = ['method' => 'CASH', 'amount_minor' => $cashMinor];
            }
            if ($upiMinor > 0) {
                $payments[] = ['method' => 'UPI', 'amount_minor' => $upiMinor];
            }

            $inv = $pos->createPosBill(
                companyId: (int) $data['company_id'],
                sessionId: (int) $data['pos_session_id'],
                billDate: $data['bill_date'],
                items: [['item_id' => (int) $data['item_id'], 'quantity' => $data['quantity'], 'tax_inclusive' => true]],
                payments: $payments,
                actor: $this->actorEmail($request),
                serviceMode: $data['service_mode'] ?? null,
                orderReference: $data['order_reference'] ?? null,
            );

            return back()->with('flash', "POS Receipt {$inv->receipt_no}");
        } catch (AccountingException $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function generateEInvoice(Request $request, int $documentId, EInvoiceAndEwayService $einv): RedirectResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer']]);

        try {
            $rec = $einv->generateEInvoice((int) $data['company_id'], $documentId, $this->actorEmail($request));

            return back()->with('flash', "IRN Generated: {$rec->ack_no}");
        } catch (AccountingException $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function runAutoBrs(Request $request, BankReconciliationService $brs): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
        ]);

        $res = $brs->autoMatch((int) $data['company_id'], (int) $data['bank_account_id'], actor: $this->actorEmail($request));

        return back()->with('flash', "Auto-BRS matched {$res['matched_count']} lines ({$res['remaining_unmatched']} unmatched)");
    }

    public function storeCheque(Request $request, ChequeAndUpiService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
            'direction' => ['required', 'in:ISSUED,RECEIVED'],
            'amount' => ['required', 'string'],
            'cheque_date' => ['required', 'date_format:Y-m-d'],
            'issue_or_receive_date' => ['required', 'date_format:Y-m-d'],
            'payee_or_drawer_name' => ['required', 'string', 'max:200'],
            'party_id' => ['nullable', 'integer'],
            'cheque_no' => ['nullable', 'string', 'max:32'],
            'cheque_book_id' => ['nullable', 'integer'],
            'is_pdc' => ['nullable', 'boolean'],
        ]);

        try {
            $chq = $cheques->recordCheque(
                companyId: (int) $data['company_id'],
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                bankAccountId: (int) $data['bank_account_id'],
                direction: $data['direction'],
                amountMinor: Money::toMinor($data['amount']),
                chequeDate: $data['cheque_date'],
                issueOrReceiveDate: $data['issue_or_receive_date'],
                payeeOrDrawerName: $data['payee_or_drawer_name'],
                partyId: ! empty($data['party_id']) ? (int) $data['party_id'] : null,
                chequeBookId: ! empty($data['cheque_book_id']) ? (int) $data['cheque_book_id'] : null,
                chequeNo: ! empty($data['cheque_no']) ? $data['cheque_no'] : null,
                isPdc: (bool) ($data['is_pdc'] ?? false),
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Recorded cheque #{$chq->cheque_no} ({$chq->status})");
        } catch (AccountingException $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function clearCheque(Request $request, int $chequeId, ChequeAndUpiService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'clear_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $chq = $cheques->clearOrMatureCheque((int) $data['company_id'], $chequeId, $data['clear_date'], forceEarlyPdc: true, actor: $this->actorEmail($request));

            return back()->with('flash', "Cheque #{$chq->cheque_no} cleared");
        } catch (AccountingException $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function storeUpiQr(Request $request, ChequeAndUpiService $cheques): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'purpose_note' => ['nullable', 'string', 'max:160'],
        ]);

        try {
            $req = $cheques->createDynamicUpiQr(
                companyId: (int) $data['company_id'],
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                bankAccountId: (int) $data['bank_account_id'],
                amountMinor: Money::toMinor($data['amount']),
                purposeNote: ! empty($data['purpose_note']) ? $data['purpose_note'] : null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Dynamic UPI QR created ({$req->txn_ref})");
        } catch (AccountingException $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function upsertFxRate(Request $request, MultiCurrencyService $fx): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'from_currency' => ['required', 'string', 'size:3'],
            'to_currency' => ['required', 'string', 'size:3'],
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'string'],
        ]);

        try {
            $fx->upsertFxRate((int) $data['company_id'], $data['from_currency'], $data['to_currency'], $data['rate_date'], $data['rate']);

            return back()->with('flash', "Saved {$data['from_currency']}/{$data['to_currency']} @ {$data['rate']}");
        } catch (AccountingException $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function runFxRevaluation(Request $request, MultiCurrencyService $fx): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'as_of_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $res = $fx->revalueOpenForeignBalances(
                (int) $data['company_id'],
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                $data['as_of_date'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "AS-11 FX Revaluation posted ({$res['revalued_documents_count']} docs)");
        } catch (AccountingException $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function storeFixedAsset(Request $request, FixedAssetService $fa): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'category_id' => ['required', 'integer'],
            'asset_code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:200'],
            'gross_cost' => ['required', 'string'],
            'purchase_date' => ['required', 'date_format:Y-m-d'],
            'put_to_use_date' => ['required', 'date_format:Y-m-d'],
            'credit_account_id' => ['required', 'integer'],
        ]);

        try {
            $asset = $fa->registerAsset(
                companyId: (int) $data['company_id'],
                branchId: (int) $data['branch_id'],
                categoryId: (int) $data['category_id'],
                assetCode: $data['asset_code'],
                name: $data['name'],
                grossCostMinor: Money::toMinor($data['gross_cost']),
                purchaseDate: $data['purchase_date'],
                putToUseDate: $data['put_to_use_date'],
                postCapitalizationVoucher: true,
                financialYearId: (int) $data['financial_year_id'],
                creditAccountId: (int) $data['credit_account_id'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Capitalized asset {$asset->asset_code}");
        } catch (AccountingException $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function runBooksDepreciation(Request $request, DepreciationService $dep): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $res = $dep->runBooksDepreciationSchedule(
                (int) $data['company_id'],
                (int) $data['financial_year_id'],
                $data['period_start'],
                $data['period_end'],
                postJournal: true,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Posted depreciation for {$res['assets_depreciated_count']} assets");
        } catch (AccountingException $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function disposeFixedAsset(Request $request, int $assetId, FixedAssetService $fa): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'disposal_date' => ['required', 'date_format:Y-m-d'],
            'proceeds' => ['required', 'string'],
            'proceeds_account_id' => ['required', 'integer'],
        ]);

        try {
            $res = $fa->disposeAsset(
                (int) $data['company_id'],
                (int) $data['financial_year_id'],
                $assetId,
                $data['disposal_date'],
                Money::toMinor($data['proceeds']),
                (int) $data['proceeds_account_id'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Disposed asset ({$res['asset']->status})");
        } catch (AccountingException $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function storeEmployee(Request $request, PayrollRunService $payroll): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'employee_code' => ['required', 'string', 'max:48'],
            'full_name' => ['required', 'string', 'max:180'],
            'designation' => ['nullable', 'string', 'max:100'],
            'date_of_joining' => ['required', 'date_format:Y-m-d'],
            'basic_monthly' => ['required', 'string'],
            'hra_pct_bps' => ['nullable', 'integer'],
            'tax_regime' => ['nullable', 'in:NEW,OLD'],
        ]);

        try {
            $emp = $payroll->createEmployee(
                (int) $data['company_id'],
                (int) $data['branch_id'],
                $data['employee_code'],
                $data['full_name'],
                $data['date_of_joining'],
                $data['designation'] ?? 'Staff',
                taxRegime: $data['tax_regime'] ?? 'NEW',
                actor: $this->actorEmail($request),
            );
            $payroll->assignSalaryStructure((int) $data['company_id'], $emp->id, $data['date_of_joining'], [
                ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor($data['basic_monthly'])],
                ['head_code' => 'HRA', 'percentage_bps' => (int) ($data['hra_pct_bps'] ?? 4000)],
            ]);

            return back()->with('flash', "Onboarded {$emp->employee_code} ({$emp->full_name})");
        } catch (AccountingException $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function runPayroll(Request $request, PayrollRunService $payroll): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'pay_period' => ['required', 'string', 'size:7'],
            'run_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $run = $payroll->runMonthlyPayroll(
                (int) $data['company_id'],
                (int) $data['financial_year_id'],
                $data['pay_period'],
                $data['run_date'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Posted payroll {$run->run_no} ({$run->employee_count} staff)");
        } catch (AccountingException $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function payPayrollRun(Request $request, int $runId, PayrollRunService $payroll): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'bank_ledger_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $run = $payroll->paySalariesViaBank((int) $data['company_id'], $runId, (int) $data['bank_ledger_account_id'], $data['payment_date'], actor: $this->actorEmail($request));

            return back()->with('flash', "Disbursed {$run->run_no} via bank");
        } catch (AccountingException $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function createBackup(Request $request, IntegrationBackupMigrationService $int): RedirectResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer']]);
        $bkp = $int->createCompanyBackup((int) $data['company_id'], $this->actorEmail($request));
        $int->verifyBackupIntegrity((int) $data['company_id'], $bkp->id);

        return back()->with('flash', "Backup {$bkp->backup_no} verified cleanly");
    }

    public function storeBackupDestination(Request $request, IntegrationBackupMigrationService $int): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'provider_type' => ['required', 'in:'.implode(',', IntegrationBackupMigrationService::VALID_BACKUP_PROVIDERS)],
            'folder_or_bucket' => ['nullable', 'string', 'max:200'],
            'region' => ['nullable', 'string', 'max:64'],
            'endpoint_url' => ['nullable', 'string', 'max:300'],
            'access_token' => ['nullable', 'string', 'max:500'],
            'access_key' => ['nullable', 'string', 'max:200'],
            'secret_key' => ['nullable', 'string', 'max:200'],
            'schedule_cron' => ['nullable', 'string', 'max:32'],
        ]);

        $creds = array_filter([
            'access_token' => $data['access_token'] ?? null,
            'access_key' => $data['access_key'] ?? null,
            'secret_key' => $data['secret_key'] ?? null,
        ]);

        try {
            $dest = $int->registerBackupDestination((int) $data['company_id'], [
                'name' => $data['name'],
                'provider_type' => $data['provider_type'],
                'folder_or_bucket' => $data['folder_or_bucket'] ?? null,
                'region' => $data['region'] ?? null,
                'endpoint_url' => $data['endpoint_url'] ?? null,
                'credentials' => $creds,
                'schedule_cron' => $data['schedule_cron'] ?? 'DAILY_0200',
            ], $this->actorEmail($request));

            return back()->with('flash', "Saved {$dest->provider_type} backup target ({$dest->name})");
        } catch (AccountingException $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function createMultiBackup(Request $request, IntegrationBackupMigrationService $int): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'destination_ids' => ['nullable', 'array'],
            'destination_ids.*' => ['integer'],
            'format' => ['nullable', 'in:JSON_BUNDLE,SQL_DUMP'],
            'encryption_passphrase' => ['nullable', 'string'],
        ]);

        try {
            $res = $int->createBackupToDestinations(
                (int) $data['company_id'],
                array_map('intval', $data['destination_ids'] ?? []),
                $data['format'] ?? 'JSON_BUNDLE',
                ! empty($data['encryption_passphrase']) ? $data['encryption_passphrase'] : null,
                true,
                $this->actorEmail($request),
            );

            return back()->with('flash', "Created multi-cloud backup {$res['backup_no']} across ".count($res['backups']).' targets');
        } catch (AccountingException $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function reviewApproval(Request $request, int $requestId, RbacAndApprovalService $rbac): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'decision' => ['required', 'in:APPROVED,REJECTED'],
        ]);

        try {
            $req = $rbac->reviewApprovalRequest((int) $data['company_id'], $requestId, $data['decision'], $this->actorEmail($request));

            return back()->with('flash', "Approval #{$req->id} {$req->status}");
        } catch (AccountingException $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function storeUdf(Request $request, UdfAttachmentPrintService $uap): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'target_entity' => ['required', 'string', 'max:48'],
            'field_key' => ['required', 'string', 'max:64'],
            'label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', 'in:TEXT,NUMBER,DATE,SELECT,BOOLEAN'],
        ]);

        $uap->defineCustomField((int) $data['company_id'], $data['target_entity'], $data['field_key'], $data['label'], $data['field_type']);

        return back()->with('flash', "Saved UDF {$data['label']}");
    }

    public function importTallyXml(Request $request, IntegrationBackupMigrationService $int): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'xml_content' => ['required', 'string'],
        ]);

        try {
            $job = $int->importTallyXml((int) $data['company_id'], (int) $data['branch_id'], (int) $data['financial_year_id'], $data['xml_content'], 'web_upload.xml', $this->actorEmail($request));

            return back()->with('flash', "Tally XML imported {$job->created_count} items");
        } catch (AccountingException $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function openPosSession(Request $request, PricingAndPosService $pos, InventoryService $inventory): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'godown_id' => ['nullable', 'integer'],
            'counter_code' => ['nullable', 'string', 'max:32'],
            'opening_cash' => ['nullable', 'string'],
        ]);

        try {
            $companyId = (int) $data['company_id'];
            $branchId = (int) $data['branch_id'];
            $godownId = ! empty($data['godown_id'])
                ? (int) $data['godown_id']
                : (int) Godown::query()->where('company_id', $companyId)->orderByDesc('is_default')->value('id');

            if (! $godownId) {
                $godownId = $inventory->createGodown($companyId, $branchId, 'MAIN', 'Main Counter Store', isDefault: true, actor: $this->actorEmail($request))->id;
            }

            $session = $pos->openSession(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: (int) $data['financial_year_id'],
                godownId: $godownId,
                counterCode: $data['counter_code'] ?? 'CTR-1',
                cashierName: $this->actorEmail($request),
                openingCashMinor: ! empty($data['opening_cash']) ? Money::toMinor($data['opening_cash']) : 0,
            );

            return back()->with('flash', "Opened POS Session {$session->counter_code}");
        } catch (AccountingException $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function syncOfflinePos(Request $request, PricingAndPosService $pos): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'bills' => ['required', 'array', 'min:1'],
            'bills.*.idempotency_key' => ['required', 'string', 'max:100'],
            'bills.*.pos_session_id' => ['required', 'integer'],
            'bills.*.bill_date' => ['required', 'date_format:Y-m-d'],
            'bills.*.items' => ['required', 'array', 'min:1'],
            'bills.*.items.*.item_id' => ['required', 'integer'],
            'bills.*.items.*.quantity' => ['required'],
            'bills.*.items.*.unit_price_minor' => ['nullable', 'integer', 'min:0'],
            'bills.*.items.*.discount_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'bills.*.items.*.discount_minor' => ['nullable', 'integer', 'min:0'],
            'bills.*.items.*.tax_inclusive' => ['nullable', 'boolean'],
            'bills.*.payments' => ['required', 'array', 'min:1'],
            'bills.*.party_id' => ['nullable', 'integer'],
            'bills.*.price_list_id' => ['nullable', 'integer'],
            'bills.*.offline_bill_no' => ['nullable', 'string', 'max:64'],
            'bills.*.service_mode' => ['nullable', 'string', 'max:32'],
            'bills.*.order_reference' => ['nullable', 'string', 'max:80'],
        ]);

        try {
            $res = $pos->syncOfflinePosBills((int) $data['company_id'], $data['bills'], $this->actorEmail($request));

            return back()->with('flash', "Synced {$res['synced_count']} offline POS bills ({$res['skipped_or_deduped_count']} already synced)");
        } catch (AccountingException $e) {
            return back()->withErrors(['pos' => $e->getMessage()]);
        }
    }

    public function pseudonymizeDpdp(Request $request, DpdpComplianceService $dpdp): RedirectResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'subject_type' => ['required', 'in:PARTY,EMPLOYEE,USER'],
            'subject_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $req = $dpdp->pseudonymizeSubject(
                (int) $data['company_id'],
                $data['subject_type'],
                (int) $data['subject_id'],
                $data['reason'],
                $this->actorEmail($request),
            );

            return back()->with('flash', "DPDP pseudonymization completed ({$req->pseudonym_token})");
        } catch (AccountingException $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }
}
