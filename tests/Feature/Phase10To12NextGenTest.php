<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\ManufacturingAndJobWorkService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Taxation\Models\GstRateSlab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class Phase10To12NextGenTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private PartyService $parties;

    private CommercialPipelineService $pipeline;

    private InventoryService $inventory;

    private LedgerService $ledger;

    private int $companyId;

    private int $branchId;

    private int $fyId;

    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->parties = app(PartyService::class);
        $this->pipeline = app(CommercialPipelineService::class);
        $this->inventory = app(InventoryService::class);
        $this->ledger = app(LedgerService::class);

        $boot = $this->org->createCompany(
            code: 'NXT10',
            name: 'NextGen Enterprise India Pvt Ltd',
            stateCode: '27',
            hoGstin: '27AAACN1234F1Z5',
            actor: 'founder',
        );

        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];

        $this->actingAsCompanyMember($this->companyId, 'ADMIN', 'cfo@nextgen.test', 'PRO', 'en');
    }

    public function test_dpi_einvoice_ims_aa_auto_brs_upi_webhook_and_messaging(): void
    {
        $cust = $this->parties->createParty(
            $this->companyId, 'CUSTOMER', 'CUST01', 'Reliance Retail Ltd',
            gstin: '27AAACR5055K1Z7', gstRegistrationType: 'REGULAR', placeOfSupplyState: '27', actor: 'cfo'
        );

        $inv = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $cust->id,
            docType: 'TAX_INVOICE',
            docDate: '2026-04-10',
            lines: [[
                'account_id' => $this->accounts['4001'],
                'description' => 'Enterprise Server Rack',
                'hsn_sac' => '8471',
                'quantity' => '1',
                'unit_price_minor' => 1000000,
                'gst_rate_bps' => 1800,
            ]],
            postImmediately: true,
            actor: 'cfo',
        );

        // 1. GSP e-Invoice Dispatch
        $einvRes = $this->postJson("/api/v1/companies/{$this->companyId}/dpi/documents/{$inv->id}/einvoice")
            ->assertStatus(201);
        $this->assertSame('GSP_EINVOICE', $einvRes->json('data.provider_type'));
        $this->assertSame('SUCCESS', $einvRes->json('data.status'));

        // 2. GSTN IMS Sync (14th-of-next-month cutoff) & Decision
        $imsSync = $this->postJson("/api/v1/companies/{$this->companyId}/dpi/ims/sync", [
            'branch_id' => $this->branchId,
            'as_of_date' => '2026-05-12',
            'supplies' => [[
                'supplier_gstin' => '27AAACP0001A1Z9',
                'invoice_no' => 'SUP-551',
                'invoice_date' => '2026-04-18',
                'taxable_minor' => 500000,
                'tax_minor' => 90000,
            ]],
        ])->assertStatus(201);

        $imsId = (int) $imsSync->json('data.0.id');
        $this->assertSame('2026-05-14', substr((string) $imsSync->json('data.0.cutoff_date'), 0, 10));

        $alerts = $this->getJson("/api/v1/companies/{$this->companyId}/dpi/ims/alerts?as_of_date=2026-05-12")
            ->assertStatus(200);
        $this->assertCount(1, $alerts->json('data'));

        $this->postJson("/api/v1/companies/{$this->companyId}/dpi/ims/{$imsId}/decide", [
            'decision' => 'ACCEPTED',
        ])->assertStatus(200)->assertJsonPath('data.action_status', 'ACCEPTED');

        // 3. RBI Account Aggregator Consent -> Activate -> Fetch & Smart Auto-BRS
        $bankSvc = app(BankAccountAndStatementService::class);
        $bank = $bankSvc->registerBankAccount(
            companyId: $this->companyId,
            bankName: 'HDFC Bank',
            accountNumber: '50200011223344',
            branchId: $this->branchId,
            ifscCode: 'HDFC0000001',
            upiVpa: 'nextgen@hdfcbank',
            upiMerchantName: 'NextGen India',
            isDefault: true,
        );

        $this->ledger->createVoucher(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            voucherType: 'RECEIPT',
            voucherDate: '2026-04-15',
            lines: [
                new VoucherLineData($bank->account_id, 'DR', 150000, lineNarration: 'UTRAA778899'),
                new VoucherLineData($this->accounts['4001'], 'CR', 150000),
            ],
            referenceNo: 'UTRAA778899',
            narration: 'AA matched NEFT',
            actor: 'cfo',
        );

        $consentRes = $this->postJson("/api/v1/companies/{$this->companyId}/dpi/aa/consents", [
            'bank_account_id' => $bank->id,
            'fip_id' => 'HDFC-FIP',
            'date_from' => '2026-04-01',
            'date_to' => '2026-04-30',
        ])->assertStatus(201);
        $consentId = (int) $consentRes->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/dpi/aa/consents/{$consentId}/activate")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'ACTIVE');

        $aaFetch = $this->postJson("/api/v1/companies/{$this->companyId}/dpi/aa/consents/{$consentId}/fetch", [
            'transactions' => [[
                'txn_date' => '2026-04-15',
                'reference_no' => 'UTRAA778899',
                'narration' => 'NEFT IN UTRAA778899',
                'direction' => 'CR',
                'amount_minor' => 150000,
            ]],
        ])->assertStatus(200);
        $this->assertSame(1, $aaFetch->json('data.imported_count'));
        $this->assertSame(1, $aaFetch->json('data.matched_count'));

        // 4. UPI Payment Gateway HMAC Webhook Verification & Settlement
        $upiSvc = app(ChequeAndUpiService::class);
        $upiReq = $upiSvc->createDynamicUpiQr(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            bankAccountId: $bank->id,
            amountMinor: 50000,
            partyId: $cust->id,
            purposeNote: 'UPI Collect Test',
            actor: 'cfo',
        );

        $payload = ['txn_ref' => $upiReq->txn_ref, 'utr_no' => 'NPCI99887766', 'paid_date' => '2026-04-16'];
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $badSigRes = $this->call(
            'POST',
            "/api/v1/companies/{$this->companyId}/dpi/upi-webhook",
            [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_UPI_SIGNATURE' => 'bad_sig'],
            $raw
        );
        $this->assertSame(403, $badSigRes->getStatusCode());

        $validSig = hash_hmac('sha256', $raw, (string) config('services.upi_pg.webhook_secret', 'dev_upi_secret'));
        $okSigRes = $this->call(
            'POST',
            "/api/v1/companies/{$this->companyId}/dpi/upi-webhook",
            [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_UPI_SIGNATURE' => $validSig],
            $raw
        );
        $this->assertSame(200, $okSigRes->getStatusCode());
        $this->assertSame('PAID', json_decode((string) $okSigRes->getContent(), true)['data']['upi_request']['status']);

        // 5. WhatsApp / Outbound Message Dispatch
        $this->postJson("/api/v1/companies/{$this->companyId}/messaging/send", [
            'channel' => 'WHATSAPP',
            'recipient' => '+919820011223',
            'template_code' => 'INVOICE_SHARE',
            'payload' => ['text' => "Invoice {$inv->doc_no} shared."],
            'related_entity_type' => 'COMMERCIAL_DOC',
            'related_entity_id' => $inv->id,
        ])->assertStatus(201)->assertJsonPath('data.status', 'SENT');
    }

    public function test_distribution_rack_bin_fefo_schemes_and_sales_routes(): void
    {
        $unit = $this->inventory->createUnit($this->companyId, 'BOX', 'Boxes', 0);
        $godown = $this->inventory->createGodown($this->companyId, $this->branchId, 'DIST1', 'Pharma & FMCG Depot', isDefault: true);
        $med = $this->inventory->createItem(
            companyId: $this->companyId,
            sku: 'MED-01',
            name: 'Paracetamol 650 Strip',
            baseUnitId: $unit->id,
            trackBatches: true,
            trackExpiry: true,
            standardCostMinor: 2500,
            sellingPriceMinor: 4000,
        );

        // Older expiry batch vs newer expiry batch
        $mvLate = $this->inventory->recordInward(
            $this->companyId, $this->branchId, $godown->id, $med->id, '20', 2500, '2026-04-01',
            batchNo: 'B-LATE', mfgDate: '2026-03-01', expiryDate: '2027-06-30'
        );
        $mvEarly = $this->inventory->recordInward(
            $this->companyId, $this->branchId, $godown->id, $med->id, '10', 2500, '2026-04-02',
            batchNo: 'B-EARLY', mfgDate: '2026-01-01', expiryDate: '2026-09-30'
        );

        $lotLate = StockCostLot::query()->where('source_movement_id', $mvLate->id)->firstOrFail();
        $lotEarly = StockCostLot::query()->where('source_movement_id', $mvEarly->id)->firstOrFail();

        $bin1 = $this->postJson("/api/v1/companies/{$this->companyId}/distribution/bins", [
            'godown_id' => $godown->id,
            'rack_code' => 'R1',
            'bin_code' => 'A1',
            'capacity_qty' => '500',
        ])->assertStatus(201)->json('data.id');

        $bin2 = $this->postJson("/api/v1/companies/{$this->companyId}/distribution/bins", [
            'godown_id' => $godown->id,
            'rack_code' => 'R2',
            'bin_code' => 'B4',
            'capacity_qty' => '500',
        ])->assertStatus(201)->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/distribution/lots/assign-bin", [
            'lot_id' => $lotEarly->id,
            'bin_id' => $bin1,
        ])->assertStatus(200);
        $this->postJson("/api/v1/companies/{$this->companyId}/distribution/lots/assign-bin", [
            'lot_id' => $lotLate->id,
            'bin_id' => $bin2,
        ])->assertStatus(200);

        // FEFO Pick for 15 boxes must pick all 10 from B-EARLY (R1-A1) first, then 5 from B-LATE (R2-B4)
        $pick = $this->getJson("/api/v1/companies/{$this->companyId}/distribution/fefo-pick?godown_id={$godown->id}&item_id={$med->id}&qty=15")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame('B-EARLY', $pick['picks'][0]['batch_no']);
        $this->assertSame('R1', $pick['picks'][0]['rack_code']);
        $this->assertSame(0, bccomp('10', $pick['picks'][0]['pick_qty'], 6));
        $this->assertSame('B-LATE', $pick['picks'][1]['batch_no']);
        $this->assertSame(0, bccomp('5', $pick['picks'][1]['pick_qty'], 6));

        // Buy 10 Get 2 Free Scheme Evaluation
        $this->postJson("/api/v1/companies/{$this->companyId}/distribution/schemes", [
            'code' => 'BXGY-10-2',
            'name' => 'Buy 10 Get 2 Free',
            'scheme_type' => 'BUY_X_GET_Y',
            'item_id' => $med->id,
            'min_qty' => '10',
            'free_qty' => '2',
            'valid_from' => '2026-04-01',
        ])->assertStatus(201);

        $eval = $this->postJson("/api/v1/companies/{$this->companyId}/distribution/schemes/evaluate", [
            'item_id' => $med->id,
            'qty' => '22',
            'unit_price_minor' => 4000,
            'as_of_date' => '2026-04-15',
        ])->assertStatus(200)->json('data');
        $this->assertSame(0, bccomp('4', $eval['free_qty'], 6));

        // Salesman Route & Visit
        $cust = $this->parties->createParty($this->companyId, 'CUSTOMER', 'CHEM1', 'City Medicals');
        $routeId = $this->postJson("/api/v1/companies/{$this->companyId}/distribution/routes", [
            'branch_id' => $this->branchId,
            'route_code' => 'RT-S1',
            'route_name' => 'South Zone Beat',
            'salesman_name' => 'Rajesh',
            'beat_day' => 'TUESDAY',
        ])->assertStatus(201)->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/distribution/visits", [
            'sales_route_id' => $routeId,
            'party_id' => $cust->id,
            'visit_date' => '2026-04-15',
            'order_amount_minor' => 450000,
            'collection_minor' => 200000,
        ])->assertStatus(201)->assertJsonPath('data.order_amount_minor', 450000);
    }

    public function test_consolidation_ind_as_115_landed_cost_mrp_and_ai_intelligence(): void
    {
        // 1. Multi-Company Consolidation & Intercompany Elimination
        $subBoot = $this->org->createCompany(
            code: 'SUB10',
            name: 'NextGen Logistics Sub Pvt Ltd',
            stateCode: '27',
            hoGstin: '27AAACS9999F1Z1',
            actor: 'founder',
        );
        $subId = $subBoot['company']->id;
        $user = auth()->user();
        $this->org->attachUserToCompany($subId, $user->id, $user->email, 'ADMIN', $subBoot['branch']->id, actor: 'seed');

        $groupId = (int) $this->postJson('/api/v1/consolidation/groups', [
            'code' => 'NXTGRP',
            'name' => 'NextGen Consolidated Group',
            'reporting_currency' => 'INR',
        ])->assertStatus(201)->json('data.id');

        $this->postJson("/api/v1/consolidation/groups/{$groupId}/members", [
            'company_id' => $this->companyId,
            'role' => 'PARENT',
            'ownership_bps' => 10000,
        ])->assertStatus(201);
        $this->postJson("/api/v1/consolidation/groups/{$groupId}/members", [
            'company_id' => $subId,
            'role' => 'SUBSIDIARY',
            'ownership_bps' => 10000,
        ])->assertStatus(201);

        // External sale on parent (Rs. 5,000) + Intercompany sale/purchase (Rs. 2,000)
        $this->ledger->createVoucher(
            $this->companyId, $this->branchId, $this->fyId, 'SALES', '2026-04-12',
            [
                new VoucherLineData($this->accounts['1002'], 'DR', 500000),
                new VoucherLineData($this->accounts['4001'], 'CR', 500000),
            ],
            actor: 'cfo'
        );

        $this->postJson("/api/v1/consolidation/groups/{$groupId}/intercompany", [
            'seller_company_id' => $this->companyId,
            'buyer_company_id' => $subId,
            'amount_minor' => 200000,
            'txn_date' => '2026-04-14',
            'fy_code' => '2026-27',
            'narration' => 'Intercompany Warehouse Fee',
        ])->assertStatus(201);

        $cons = $this->getJson("/api/v1/consolidation/groups/{$groupId}/statements?fy_code=2026-27")
            ->assertStatus(200)
            ->json('data');

        $this->assertSame(700000, $cons['consolidated_pnl']['gross_revenue_minor']);
        $this->assertSame(200000, $cons['intercompany_eliminated_minor']);
        $this->assertSame(500000, $cons['consolidated_pnl']['consolidated_revenue_minor']);
        $this->assertTrue($cons['consolidated_balance_sheet']['is_balanced']);

        // 2. Ind AS 115 Deferred Revenue Schedule + Recognition Journal
        $currLiabGrpId = (int) AccountGroup::query()
            ->where('company_id', $this->companyId)
            ->where('code', 'CURR_LIAB')
            ->value('id');
        $defRevAcc = $this->ledger->createAccount(
            $this->companyId, $currLiabGrpId, '2095', 'Deferred SaaS Revenue', 'CR',
            accountSubtype: 'OTHER_LIABILITY', actor: 'cfo'
        );

        $schedId = (int) $this->postJson("/api/v1/companies/{$this->companyId}/accounting/revenue-schedules", [
            'branch_id' => $this->branchId,
            'financial_year_id' => $this->fyId,
            'schedule_type' => 'DEFERRED_REVENUE',
            'contract_ref' => 'SaaS-AMC-2026',
            'deferred_account_id' => $defRevAcc->id,
            'recognition_account_id' => $this->accounts['4001'],
            'total_amount_minor' => 1200000,
            'periods_count' => 12,
            'start_date' => '2026-04-01',
            'counter_account_id' => $this->accounts['1002'],
        ])->assertStatus(201)->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/accounting/revenue-schedules/{$schedId}/recognize", [
            'as_of_date' => '2026-06-30',
        ])->assertStatus(200)->assertJsonPath('data.recognized_count', 3);

        // 3. Landed Cost Allocation & Multi-level BOM MRP Netting
        $pcs = $this->inventory->createUnit($this->companyId, 'PCS', 'Pieces', 0);
        $wh = $this->inventory->createGodown($this->companyId, $this->branchId, 'MFG1', 'Main Plant', isDefault: true);
        $rawChip = $this->inventory->createItem($this->companyId, 'RAW-CHIP', 'Controller IC', $pcs->id, standardCostMinor: 10000);
        $subBoard = $this->inventory->createItem($this->companyId, 'SUB-PCB', 'Assembled PCB', $pcs->id, standardCostMinor: 25000);
        $finishedCtrl = $this->inventory->createItem($this->companyId, 'FIN-CTRL', 'Smart Meter Pro', $pcs->id, standardCostMinor: 50000);

        $rawMv = $this->inventory->recordInward($this->companyId, $this->branchId, $wh->id, $rawChip->id, '10', 10000, '2026-04-05');
        $rawLot = StockCostLot::query()->where('source_movement_id', $rawMv->id)->firstOrFail();

        // Capitalize Rs. 500 freight across 10 RAW-CHIP units -> unit cost becomes 10000 + 5000 = 15000 minor
        $this->postJson("/api/v1/companies/{$this->companyId}/erp/landed-costs", [
            'branch_id' => $this->branchId,
            'financial_year_id' => $this->fyId,
            'cost_date' => '2026-04-06',
            'clearing_account_id' => $this->accounts['5101'],
            'total_charge_minor' => 50000,
            'lot_ids' => [$rawLot->id],
            'basis' => 'VALUE',
        ])->assertStatus(201);
        $this->assertSame(15000, $rawLot->fresh()->unit_cost_minor);

        $mfgSvc = app(ManufacturingAndJobWorkService::class);
        $mfgSvc->createBom($this->companyId, $subBoard->id, 'BOM-PCB', 'PCB Assembly', '1', 0, [
            ['component_item_id' => $rawChip->id, 'qty_required' => '2'],
        ]);
        $mfgSvc->createBom($this->companyId, $finishedCtrl->id, 'BOM-CTRL', 'Smart Meter Build', '1', 0, [
            ['component_item_id' => $subBoard->id, 'qty_required' => '1'],
        ]);

        // Demand 8 finished controllers -> need 8 PCB -> need 16 chips - 10 on hand = net shortage 6 chips!
        $mrp = $this->postJson("/api/v1/companies/{$this->companyId}/erp/mrp/run", [
            'run_date' => '2026-04-15',
            'demands' => [['item_id' => $finishedCtrl->id, 'qty' => '8']],
        ])->assertStatus(201)->json('data.net_requirements_json');

        $chipReq = collect($mrp)->firstWhere('item_id', $rawChip->id);
        $this->assertSame('PROCURE', $chipReq['action']);
        $this->assertSame(0, bccomp('6', $chipReq['shortage_qty'], 6));

        // 4. AI OCR Bill Extraction + 3-Way Match + Anomaly Scan (Dup Bill + GST Slab Mismatch + Threshold Split) + Cash Forecast + Copilot
        $ocr = $this->postJson("/api/v1/companies/{$this->companyId}/intelligence/ocr-bill", [
            'branch_id' => $this->branchId,
            'financial_year_id' => $this->fyId,
            'raw_text' => "Vendor: Metro Office Rentals\nGSTIN: 27AAACM1111F1Z2\nInvoice No: RENT-2026-01\nRent charges\nGrand Total: Rs. 11800\nGST 18%",
            'create_draft_bill' => true,
        ])->assertStatus(201)->json('data');

        $this->assertSame('DRAFT_CREATED', $ocr['status']);
        $this->assertSame('RENT-2026-01', $ocr['invoice_no']);
        $this->assertSame(1180000, $ocr['detected_total_minor']);

        // Three-way match on unlinked OCR draft bill flags NO_LINKED_PO_OR_GRN
        $twm = $this->getJson("/api/v1/companies/{$this->companyId}/intelligence/documents/{$ocr['commercial_document_id']}/three-way-match")
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('HOLD_DISCREPANCY', $twm['match_status']);

        // Add GST Rate Slab mismatch (8471 should be 18% but billed at 5%) + Duplicate Purchase Bill
        $vend = $this->parties->createParty($this->companyId, 'VENDOR', 'VND10', 'Alpha Traders', gstin: '27AAACA1111B1Z4');
        GstRateSlab::query()->create([
            'company_id' => $this->companyId,
            'hsn_sac' => '8471',
            'description' => 'IT Hardware 18%',
            'gst_rate_bps' => 1800,
            'effective_from' => '2026-04-01',
        ]);
        $this->pipeline->createDocument(
            $this->companyId, $this->branchId, $this->fyId, $vend->id, 'PURCHASE_BILL', '2026-04-10',
            [['account_id' => $this->accounts['5001'], 'hsn_sac' => '8471', 'description' => 'Router', 'quantity' => '1', 'unit_price_minor' => 100000, 'gst_rate_bps' => 500]],
            referenceNo: 'DUP-INV-77', postImmediately: false, actor: 'cfo'
        );
        $this->pipeline->createDocument(
            $this->companyId, $this->branchId, $this->fyId, $vend->id, 'PURCHASE_BILL', '2026-04-11',
            [['account_id' => $this->accounts['5001'], 'hsn_sac' => '8471', 'description' => 'Router', 'quantity' => '1', 'unit_price_minor' => 100000, 'gst_rate_bps' => 500]],
            referenceNo: 'DUP-INV-77', postImmediately: false, actor: 'cfo'
        );

        app(RbacAndApprovalService::class)->addApprovalRule($this->companyId, 'VOUCHER', 100000, 'APPROVER');
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'JOURNAL', '2026-04-12', [
            new VoucherLineData($this->accounts['5201'], 'DR', 90000),
            new VoucherLineData($this->accounts['1001'], 'CR', 90000),
        ], actor: 'cfo');
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'JOURNAL', '2026-04-12', [
            new VoucherLineData($this->accounts['5201'], 'DR', 95000),
            new VoucherLineData($this->accounts['1001'], 'CR', 95000),
        ], actor: 'cfo');

        $anomalies = $this->postJson("/api/v1/companies/{$this->companyId}/intelligence/anomalies/scan", [
            'as_of_date' => '2026-05-12',
        ])->assertStatus(200)->json('data');

        $cats = collect($anomalies)->pluck('category')->all();
        $this->assertContains('DUPLICATE_BILL', $cats);
        $this->assertContains('THRESHOLD_SPLIT', $cats);
        $this->assertContains('GST_MISMATCH', $cats);

        // 13-Week Cash Flow Forecast
        $forecast = $this->getJson("/api/v1/companies/{$this->companyId}/intelligence/cash-forecast")
            ->assertStatus(200)
            ->json('data');
        $this->assertCount(13, $forecast['weeks']);

        // Multilingual CFO Copilot (Hinglish & English)
        $copilotHi = $this->postJson("/api/v1/companies/{$this->companyId}/intelligence/copilot", [
            'financial_year_id' => $this->fyId,
            'question' => 'Kitna munafa hua?',
        ])->assertStatus(200)->json('data');
        $this->assertStringContainsString('Net Profit', $copilotHi['answer']);
    }

    public function test_phase12_health_cert_in_siem_scheduler_and_web_routes(): void
    {
        // Health endpoint
        $health = $this->getJson('/api/v1/health')->assertStatus(200)->json();
        $this->assertSame('ok', $health['status']);
        $this->assertSame('Asia/Kolkata', $health['timezone']);
        $this->assertGreaterThanOrEqual(4, $health['immutability_triggers']);

        // CERT-In 180-day JSON log channel configured
        $certIn = config('logging.channels.cert_in_siem');
        $this->assertSame('daily', $certIn['driver']);
        $this->assertSame(180, $certIn['days']);

        // Daily maintenance command executes cleanly
        $exitCode = Artisan::call('ledgercraft:daily-maintenance', ['--date' => '2026-05-12']);
        $this->assertSame(0, $exitCode);

        // Localized preferences + Simple Mode Copilot & OCR + Pro NextGen web views
        $this->post('/preferences', ['locale' => 'hi', 'ui_mode' => 'SIMPLE'])
            ->assertRedirect()
            ->assertSessionHas('flash', 'पसंद सेव हो गई।');

        $this->postJson('/simple/copilot', ['question' => 'Cash aur bank balance kitna hai?'])
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['answer', 'metrics']]);

        $this->post('/simple/ocr-bill', [
            'raw_bill_text' => "Vendor: Sai Traders\nGSTIN: 27AAACS5555F1Z1\nInvoice No: SAI-12\nGrand Total: Rs. 2360 GST 18%",
            'create_draft_bill' => true,
        ])->assertRedirect();

        $this->get('/pro/distribution')->assertStatus(200);
        $this->get('/pro/intelligence')->assertStatus(200);
        $this->get('/pro/consolidation')->assertStatus(200);
    }
}
