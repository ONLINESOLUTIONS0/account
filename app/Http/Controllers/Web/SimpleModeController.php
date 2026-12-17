<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Intelligence\Services\FinanceIntelligenceService;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\Unit;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Http\Controllers\Controller;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Serves the zero-jargon "Simple Mode" UI tailored for shopkeepers, founders,
 * and everyday operators while posting 100% compliant double-entry & GST records underneath.
 */
final class SimpleModeController extends Controller
{
    public function entry(Request $request, TenantContext $ctx, FinancialReportService $reports, BillSettlementService $settlements, InventoryService $inventory): Response|RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        if (! $resolved['company']) {
            return redirect()->route('login')->with('error', 'No active company found for your account.');
        }

        if ($resolved['ui_mode'] === 'PRO') {
            return redirect()->route('pro.section', ['section' => 'overview']);
        }

        return $this->renderHome($resolved, $reports, $settlements, $inventory);
    }

    public function home(Request $request, TenantContext $ctx, FinancialReportService $reports, BillSettlementService $settlements, InventoryService $inventory): Response
    {
        $resolved = $ctx->resolveForRequest($request);
        abort_unless($resolved['company'] !== null, 403, 'No active company assigned.');

        return $this->renderHome($resolved, $reports, $settlements, $inventory);
    }

    private function renderHome(array $resolved, FinancialReportService $reports, BillSettlementService $settlements, InventoryService $inventory): Response
    {
        $company = $resolved['company'];
        $fy = $resolved['fy'];

        $tb = $fy ? $reports->getTrialBalance($company->id, $fy->id) : ['accounts' => []];
        $cashAndBankMinor = 0;
        $monthSalesMinor = 0;

        foreach ($tb['accounts'] ?? [] as $acc) {
            if (in_array($acc['account_subtype'] ?? '', ['CASH', 'BANK'], true)) {
                $cashAndBankMinor += ((int) $acc['closing_dr_minor']) - ((int) $acc['closing_cr_minor']);
            }
        }

        $monthStart = date('Y-m-01');
        $monthEnd = date('Y-m-t');
        $monthSalesMinor = (int) CommercialDocument::query()
            ->where('company_id', $company->id)
            ->whereIn('doc_type', ['TAX_INVOICE', 'BILL_OF_SUPPLY', 'EXPORT_INVOICE'])
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->whereBetween('doc_date', [$monthStart, $monthEnd])
            ->sum('grand_total_minor');

        $arAging = $settlements->getAgingReport($company->id, 'CUSTOMER');
        $apAging = $settlements->getAgingReport($company->id, 'VENDOR');
        $stockSummary = $inventory->getStockSummary($company->id);

        $recentBills = CommercialDocument::query()
            ->where('company_id', $company->id)
            ->with('party')
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $recentVouchers = Voucher::query()
            ->where('company_id', $company->id)
            ->whereIn('voucher_type', ['RECEIPT', 'PAYMENT', 'SALES', 'PURCHASE'])
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $pendingPoCount = CommercialDocument::query()
            ->where('company_id', $company->id)
            ->where('doc_type', 'PURCHASE_ORDER')
            ->whereIn('status', ['OPEN', 'PARTIALLY_CONVERTED'])
            ->count();

        $todayPosCount = \App\Domains\Inventory\Models\PosInvoice::query()
            ->where('company_id', $company->id)
            ->where('bill_date', date('Y-m-d'))
            ->where('status', 'COMPLETED')
            ->count();

        return Inertia::render('Simple/Home', [
            'summary' => [
                'to_receive_minor' => (int) ($arAging['total_outstanding_minor'] ?? 0),
                'to_pay_minor' => (int) ($apAging['total_outstanding_minor'] ?? 0),
                'cash_and_bank_minor' => $cashAndBankMinor,
                'month_sales_minor' => $monthSalesMinor,
                'stock_value_minor' => (int) ($stockSummary['total_valuation_minor'] ?? 0),
                'low_stock_count' => count($inventory->getReorderAlerts($company->id)),
                'expiry_alerts_count' => count($inventory->getBatchExpiryAlerts($company->id)),
                'pending_po_count' => $pendingPoCount,
                'today_pos_count' => $todayPosCount,
            ],
            'recentBills' => $recentBills,
            'recentVouchers' => $recentVouchers,
        ]);
    }

    public function billPage(Request $request, TenantContext $ctx): Response
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $customers = Party::query()
            ->where('company_id', $company->id)
            ->whereIn('party_type', ['CUSTOMER', 'BOTH'])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'phone', 'gstin', 'place_of_supply_state']);

        $items = Item::query()
            ->where('company_id', $company->id)
            ->with('baseUnit')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'hsn_sac', 'gst_rate_bps', 'selling_price_minor', 'base_unit_id']);

        $recentInvoices = CommercialDocument::query()
            ->where('company_id', $company->id)
            ->whereIn('doc_type', ['TAX_INVOICE', 'BILL_OF_SUPPLY'])
            ->with('party')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return Inertia::render('Simple/QuickBill', [
            'customers' => $customers,
            'items' => $items,
            'recentInvoices' => $recentInvoices,
            'defaultDate' => date('Y-m-d'),
        ]);
    }

    public function storeQuickBill(
        Request $request,
        TenantContext $ctx,
        CommercialPipelineService $pipeline,
        ChequeAndUpiService $upi,
    ): RedirectResponse {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:300'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'string'],
            'lines.*.gst_rate_pct' => ['required', 'numeric', 'min:0', 'max:40'],
            'include_upi_link' => ['nullable', 'boolean'],
        ]);

        try {
            $defaultGodownId = Godown::query()
                ->where('company_id', $company->id)
                ->orderByDesc('is_default')
                ->value('id');

            $docLines = [];
            foreach ($data['lines'] as $l) {
                $itemId = ! empty($l['item_id']) ? (int) $l['item_id'] : null;
                $docLines[] = [
                    'item_id' => $itemId,
                    'godown_id' => $itemId ? $defaultGodownId : null,
                    'description' => $l['description'],
                    'quantity' => (string) $l['quantity'],
                    'unit_price_minor' => Money::toMinor($l['unit_price']),
                    'gst_rate_bps' => (int) round((float) $l['gst_rate_pct'] * 100),
                ];
            }

            $doc = $pipeline->createDocument(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                partyId: (int) $data['party_id'],
                docType: 'TAX_INVOICE',
                docDate: $data['doc_date'],
                lines: $docLines,
                postImmediately: true,
                actor: $this->actorEmail($request),
            );

            $upiNote = '';
            if ($request->boolean('include_upi_link')) {
                $bankId = \App\Domains\Banking\Models\BankAccount::query()
                    ->where('company_id', $company->id)
                    ->whereNotNull('upi_vpa')
                    ->value('id');
                if ($bankId && $doc->grand_total_minor > 0) {
                    $qr = $upi->createDynamicUpiQr(
                        companyId: $company->id,
                        branchId: $branch->id,
                        financialYearId: $fy->id,
                        bankAccountId: (int) $bankId,
                        amountMinor: (int) $doc->grand_total_minor,
                        partyId: (int) $data['party_id'],
                        documentId: $doc->id,
                        purposeNote: "Bill {$doc->doc_no}",
                        actor: $this->actorEmail($request),
                    );
                    $upiNote = " | UPI Ref: {$qr->txn_ref} | Pay Link: ".url("/pay/{$qr->payment_link_token}");
                }
            }

            return back()->with('flash', "Bill {$doc->doc_no} created (".Money::formatIndian((int) $doc->grand_total_minor).')'.$upiNote);
        } catch (AccountingException $e) {
            return back()->withErrors(['simple_bill' => $e->getMessage()]);
        }
    }

    public function moneyInPage(Request $request, TenantContext $ctx, BillSettlementService $settlements): Response
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $customers = Party::query()
            ->where('company_id', $company->id)
            ->whereIn('party_type', ['CUSTOMER', 'BOTH'])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'phone']);

        $cashBankAccounts = Account::query()
            ->where('company_id', $company->id)
            ->whereIn('account_subtype', ['CASH', 'BANK'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_subtype']);

        return Inertia::render('Simple/MoneyIn', [
            'customers' => $customers,
            'cashBankAccounts' => $cashBankAccounts,
            'arAging' => $settlements->getAgingReport($company->id, 'CUSTOMER'),
            'defaultDate' => date('Y-m-d'),
        ]);
    }

    public function storeMoneyIn(Request $request, TenantContext $ctx, BillSettlementService $settlements): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'account_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $res = $settlements->recordPartyReceiptOrPayment(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                partyId: (int) $data['party_id'],
                cashOrBankAccountId: (int) $data['account_id'],
                amountMinor: Money::toMinor($data['amount']),
                settlementDate: $data['settlement_date'],
                direction: 'RECEIPT',
                referenceNo: $data['reference_no'] ?? null,
                autoAllocateFifo: true,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Money received & recorded ({$res['voucher']->voucher_no}).");
        } catch (AccountingException $e) {
            return back()->withErrors(['money_in' => $e->getMessage()]);
        }
    }

    public function moneyOutPage(Request $request, TenantContext $ctx, BillSettlementService $settlements): Response
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $vendors = Party::query()
            ->where('company_id', $company->id)
            ->whereIn('party_type', ['VENDOR', 'BOTH'])
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'phone']);

        $cashBankAccounts = Account::query()
            ->where('company_id', $company->id)
            ->whereIn('account_subtype', ['CASH', 'BANK'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'account_subtype']);

        $expenseAccounts = Account::query()
            ->where('company_id', $company->id)
            ->whereHas('group', fn ($q) => $q->where('root_type', 'EXPENSE'))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return Inertia::render('Simple/MoneyOut', [
            'vendors' => $vendors,
            'cashBankAccounts' => $cashBankAccounts,
            'expenseAccounts' => $expenseAccounts,
            'apAging' => $settlements->getAgingReport($company->id, 'VENDOR'),
            'defaultDate' => date('Y-m-d'),
        ]);
    }

    public function storeMoneyOut(
        Request $request,
        TenantContext $ctx,
        BillSettlementService $settlements,
        LedgerService $ledger,
    ): RedirectResponse {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $data = $request->validate([
            'out_type' => ['required', 'in:SUPPLIER,EXPENSE'],
            'party_id' => ['required_if:out_type,SUPPLIER', 'nullable', 'integer'],
            'expense_account_id' => ['required_if:out_type,EXPENSE', 'nullable', 'integer'],
            'cash_or_bank_account_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            $amountMinor = Money::toMinor($data['amount']);
            $actor = $this->actorEmail($request);

            if ($data['out_type'] === 'SUPPLIER') {
                $res = $settlements->recordPartyReceiptOrPayment(
                    companyId: $company->id,
                    branchId: $branch->id,
                    financialYearId: $fy->id,
                    partyId: (int) $data['party_id'],
                    cashOrBankAccountId: (int) $data['cash_or_bank_account_id'],
                    amountMinor: $amountMinor,
                    settlementDate: $data['payment_date'],
                    direction: 'PAYMENT',
                    autoAllocateFifo: true,
                    actor: $actor,
                );

                return back()->with('flash', "Supplier payment recorded ({$res['voucher']->voucher_no}).");
            }

            $voucher = $ledger->createVoucher(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                voucherType: 'PAYMENT',
                voucherDate: $data['payment_date'],
                lines: [
                    new VoucherLineData((int) $data['expense_account_id'], 'DR', $amountMinor, lineNarration: $data['note'] ?? 'Business Expense'),
                    new VoucherLineData((int) $data['cash_or_bank_account_id'], 'CR', $amountMinor, lineNarration: $data['note'] ?? 'Business Expense'),
                ],
                narration: $data['note'] ?: 'Business Expense',
                actor: $actor,
            );

            return back()->with('flash', "Expense recorded ({$voucher->voucher_no}).");
        } catch (AccountingException $e) {
            return back()->withErrors(['money_out' => $e->getMessage()]);
        }
    }

    public function stockPage(Request $request, TenantContext $ctx, InventoryService $inventory): Response
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $units = Unit::query()->where('company_id', $company->id)->orderBy('code')->get(['id', 'code', 'name']);
        $godowns = Godown::query()->where('company_id', $company->id)->orderByDesc('is_default')->get(['id', 'code', 'name']);

        return Inertia::render('Simple/Stock', [
            'stockSummary' => $inventory->getStockSummary($company->id),
            'reorderAlerts' => $inventory->getReorderAlerts($company->id),
            'units' => $units,
            'godowns' => $godowns,
            'defaultDate' => date('Y-m-d'),
        ]);
    }

    public function storeQuickStock(Request $request, TenantContext $ctx, InventoryService $inventory): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        abort_unless($company && $branch, 403);

        $data = $request->validate([
            'action_mode' => ['required', 'in:NEW_ITEM,ADD_STOCK'],
            'item_id' => ['required_if:action_mode,ADD_STOCK', 'nullable', 'integer'],
            'name' => ['required_if:action_mode,NEW_ITEM', 'nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:80'],
            'sku' => ['nullable', 'string', 'max:64'],
            'selling_price' => ['required_if:action_mode,NEW_ITEM', 'nullable', 'string'],
            'cost_price' => ['nullable', 'string'],
            'gst_rate_pct' => ['nullable', 'numeric', 'min:0', 'max:40'],
            'qty' => ['required', 'numeric', 'gt:0'],
            'godown_id' => ['nullable', 'integer'],
        ]);

        try {
            $actor = $this->actorEmail($request);
            $godownId = ! empty($data['godown_id'])
                ? (int) $data['godown_id']
                : (int) Godown::query()->where('company_id', $company->id)->orderByDesc('is_default')->value('id');

            if (! $godownId) {
                $godownId = $inventory->createGodown($company->id, $branch->id, 'MAIN', 'Main Store', isDefault: true, actor: $actor)->id;
            }

            if ($data['action_mode'] === 'NEW_ITEM') {
                $unitId = (int) Unit::query()->where('company_id', $company->id)->orderBy('id')->value('id');
                if (! $unitId) {
                    $unitId = $inventory->createUnit($company->id, 'PCS', 'Pieces', 0)->id;
                }

                $sku = ! empty($data['sku'])
                    ? strtoupper(trim($data['sku']))
                    : 'ITM-'.strtoupper(substr(md5((string) microtime(true)), 0, 6));

                $sellMinor = Money::toMinor($data['selling_price']);
                $costMinor = ! empty($data['cost_price']) ? Money::toMinor($data['cost_price']) : $sellMinor;
                $item = $inventory->createItem(
                    companyId: $company->id,
                    sku: $sku,
                    name: trim((string) $data['name']),
                    baseUnitId: $unitId,
                    gstRateBps: (int) round((float) ($data['gst_rate_pct'] ?? 18) * 100),
                    standardCostMinor: $costMinor,
                    sellingPriceMinor: $sellMinor,
                    reorderLevelQty: '5',
                    actor: $actor,
                    category: $data['category'] ?? null,
                );

                $inventory->recordInward(
                    companyId: $company->id,
                    branchId: $branch->id,
                    godownId: $godownId,
                    itemId: $item->id,
                    qty: (string) $data['qty'],
                    unitCostMinor: $costMinor,
                    movementDate: date('Y-m-d'),
                    movementType: 'OPENING',
                    notes: 'Simple Mode Quick Item',
                );

                return back()->with('flash', "Added {$item->name} with {$data['qty']} units in stock.");
            }

            $item = Item::query()->where('company_id', $company->id)->findOrFail((int) $data['item_id']);
            $costMinor = ! empty($data['cost_price'])
                ? Money::toMinor($data['cost_price'])
                : ($item->standard_cost_minor > 0 ? $item->standard_cost_minor : $item->selling_price_minor);

            $inventory->recordInward(
                companyId: $company->id,
                branchId: $branch->id,
                godownId: $godownId,
                itemId: $item->id,
                qty: (string) $data['qty'],
                unitCostMinor: $costMinor,
                movementDate: date('Y-m-d'),
                movementType: 'PURCHASE_IN',
                notes: 'Simple Mode Stock Inward',
            );

            return back()->with('flash', "Added {$data['qty']} units to {$item->name}.");
        } catch (AccountingException $e) {
            return back()->withErrors(['stock' => $e->getMessage()]);
        }
    }

    public function storeQuickParty(Request $request, TenantContext $ctx, PartyService $parties): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'party_type' => ['required', 'in:CUSTOMER,VENDOR,BOTH'],
            'name' => ['required', 'string', 'max:200'],
            'phone' => ['nullable', 'string', 'max:32'],
            'gstin' => ['nullable', 'string', 'max:20'],
        ]);

        try {
            $code = 'PTY-'.strtoupper(substr(md5($data['name'].microtime(true)), 0, 6));
            $party = $parties->createParty(
                companyId: $company->id,
                partyType: $data['party_type'],
                code: $code,
                name: trim($data['name']),
                gstin: $data['gstin'] ?? null,
                gstRegistrationType: ! empty($data['gstin']) ? 'REGULAR' : 'CONSUMER',
                phone: $data['phone'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Saved contact {$party->name}.");
        } catch (AccountingException $e) {
            return back()->withErrors(['party' => $e->getMessage()]);
        }
    }

    public function askCopilot(
        Request $request,
        TenantContext $ctx,
        FinanceIntelligenceService $intelligence,
    ): RedirectResponse|JsonResponse {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $fy = $resolved['fy'];
        abort_unless($company && $fy, 403);

        $data = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ]);

        $result = $intelligence->answerCopilotQuery($company->id, $fy->id, $data['question']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $result]);
        }

        return back()->with('flash', $result['answer']);
    }

    public function scanBillOcr(
        Request $request,
        TenantContext $ctx,
        FinanceIntelligenceService $intelligence,
    ): RedirectResponse|JsonResponse {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $data = $request->validate([
            'raw_bill_text' => ['required', 'string', 'max:8000'],
            'create_draft_bill' => ['nullable', 'boolean'],
        ]);

        $ocr = $intelligence->extractVendorBillOcr(
            companyId: $company->id,
            branchId: $branch->id,
            financialYearId: $fy->id,
            rawBillText: $data['raw_bill_text'],
            sourceChannel: 'WEB_SIMPLE',
            createDraftBill: (bool) ($data['create_draft_bill'] ?? true),
            actor: $this->actorEmail($request),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $ocr], 201);
        }

        $amtFormatted = Money::formatIndian((int) $ocr->detected_total_minor);
        $flash = match ($request->user()?->locale) {
            'hi' => "बिल {$ocr->invoice_no} स्कैन हो गया ({$amtFormatted})।",
            'hinglish' => "Bill {$ocr->invoice_no} scan ho gaya ({$amtFormatted}).",
            default => "Bill {$ocr->invoice_no} scanned ({$amtFormatted}).",
        };

        return back()->with('flash', $flash);
    }
}
