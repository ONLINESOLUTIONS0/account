<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Inventory\Exceptions\InsufficientStockException;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\ManufacturingAndJobWorkService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3InventoryPosTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private InventoryService $inv;

    private ManufacturingAndJobWorkService $mfg;

    private PricingAndPosService $pos;

    private CommercialPipelineService $pipeline;

    private PartyService $parties;

    private FinancialReportService $reports;

    private int $companyId;

    private int $branchId;

    private int $fyId;

    private int $pcsId;

    private int $boxId;

    private int $mainGodownId;

    private int $branchGodownId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->inv = app(InventoryService::class);
        $this->mfg = app(ManufacturingAndJobWorkService::class);
        $this->pos = app(PricingAndPosService::class);
        $this->pipeline = app(CommercialPipelineService::class);
        $this->parties = app(PartyService::class);
        $this->reports = app(FinancialReportService::class);

        $boot = $this->org->createCompany(code: 'VORTEX', name: 'Vortex Retail & Mfg Pvt Ltd', actor: 'founder');
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;

        $this->pcsId = $this->inv->createUnit($this->companyId, 'PCS', 'Pieces', 0)->id;
        $this->boxId = $this->inv->createUnit($this->companyId, 'BOX', 'Box (12 Pcs)', 2)->id;
        $this->inv->addUnitConversion($this->companyId, $this->boxId, $this->pcsId, '12');

        $this->mainGodownId = $this->inv->createGodown($this->companyId, $this->branchId, 'MAIN', 'Main Warehouse', isDefault: true)->id;
        $this->branchGodownId = $this->inv->createGodown($this->companyId, $this->branchId, 'STORE', 'Retail Store')->id;
    }

    public function test_fifo_lifo_avco_valuation_and_multi_unit_conversion(): void
    {
        // 1. FIFO Item: Buy 1 BOX (=12 PCS) @ ₹1,200/BOX (₹100/pc), then 12 PCS @ ₹150/pc
        $fifo = $this->inv->createItem($this->companyId, 'FIFO-1', 'FIFO Widget', $this->pcsId, valuationMethod: 'FIFO');
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $fifo->id, '1', Money::toMinor('1200'), '2026-04-01', unitId: $this->boxId);
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $fifo->id, '12', Money::toMinor('150'), '2026-04-05');

        $outFifo = $this->inv->recordOutward($this->companyId, $this->branchId, $this->mainGodownId, $fifo->id, '15', '2026-04-10');
        // 12 * 100 + 3 * 150 = 1,650
        $this->assertSame(Money::toMinor('1650'), $outFifo['total_cost_minor']);

        // 2. LIFO Item: same inward lots -> selling 15 consumes 12 * 150 + 3 * 100 = 2,100
        $lifo = $this->inv->createItem($this->companyId, 'LIFO-1', 'LIFO Widget', $this->pcsId, valuationMethod: 'LIFO');
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $lifo->id, '12', Money::toMinor('100'), '2026-04-01');
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $lifo->id, '12', Money::toMinor('150'), '2026-04-05');
        $outLifo = $this->inv->recordOutward($this->companyId, $this->branchId, $this->mainGodownId, $lifo->id, '15', '2026-04-10');
        $this->assertSame(Money::toMinor('2100'), $outLifo['total_cost_minor']);

        // 3. AVCO Item: avg (12*100 + 12*150)/24 = 125 -> selling 10 = 1,250
        $avco = $this->inv->createItem($this->companyId, 'AVCO-1', 'AVCO Widget', $this->pcsId, valuationMethod: 'AVCO');
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $avco->id, '12', Money::toMinor('100'), '2026-04-01');
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $avco->id, '12', Money::toMinor('150'), '2026-04-05');
        $outAvco = $this->inv->recordOutward($this->companyId, $this->branchId, $this->mainGodownId, $avco->id, '10', '2026-04-10');
        $this->assertSame(Money::toMinor('1250'), $outAvco['total_cost_minor']);

        // 4. Reject negative stock
        $this->expectException(InsufficientStockException::class);
        $this->inv->recordOutward($this->companyId, $this->branchId, $this->mainGodownId, $fifo->id, '50', '2026-04-12');
    }

    public function test_batch_expiry_serial_tracking_and_composite_bundle(): void
    {
        $pharma = $this->inv->createItem(
            $this->companyId,
            'MED-01',
            'Vitamin D3 Strip',
            $this->pcsId,
            trackBatches: true,
            trackExpiry: true,
        );
        $this->inv->recordInward(
            $this->companyId,
            $this->branchId,
            $this->mainGodownId,
            $pharma->id,
            '10',
            Money::toMinor('50'),
            '2026-04-01',
            batchNo: 'B-EXP-01',
            expiryDate: '2026-04-25',
        );

        $alerts = $this->inv->getBatchExpiryAlerts($this->companyId, '2026-04-15', withinDays: 30);
        $this->assertCount(1, $alerts);
        $this->assertSame('EXPIRING_SOON', $alerts[0]['alert_status']);

        $phone = $this->inv->createItem($this->companyId, 'PHN-01', 'Smartphone Pro', $this->pcsId, trackSerials: true);
        $this->inv->recordInward(
            $this->companyId,
            $this->branchId,
            $this->mainGodownId,
            $phone->id,
            '2',
            Money::toMinor('20000'),
            '2026-04-02',
            serialNos: ['IMEI-1001', 'IMEI-1002'],
        );

        $charger = $this->inv->createItem($this->companyId, 'CHG-01', 'Fast Charger', $this->pcsId);
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $charger->id, '5', Money::toMinor('500'), '2026-04-02');

        $combo = $this->inv->createItem(
            $this->companyId,
            'COMBO-1',
            'Charger + Strip Combo',
            $this->pcsId,
            itemType: 'BUNDLE',
            bundleComponents: [
                ['component_item_id' => $charger->id, 'quantity' => 2],
            ],
        );

        $outCombo = $this->inv->recordOutward($this->companyId, $this->branchId, $this->mainGodownId, $combo->id, '2', '2026-04-05');
        $this->assertSame(Money::toMinor('2000'), $outCombo['total_cost_minor']);

        $outPhone = $this->inv->recordOutward(
            $this->companyId,
            $this->branchId,
            $this->mainGodownId,
            $phone->id,
            '1',
            '2026-04-06',
            serialNos: ['IMEI-1001'],
        );
        $this->assertSame(Money::toMinor('20000'), $outPhone['total_cost_minor']);
    }

    public function test_inter_godown_transfer_physical_verification_and_ageing(): void
    {
        $item = $this->inv->createItem(
            $this->companyId,
            'CAB-01',
            'Cat6 Cable Roll',
            $this->pcsId,
            standardCostMinor: Money::toMinor('3000'),
            reorderLevelQty: '5',
        );
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $item->id, '6', Money::toMinor('3000'), '2026-04-01');

        $xfer = $this->inv->transferStock($this->companyId, $this->branchId, $item->id, $this->mainGodownId, $this->branchGodownId, '2', '2026-04-10');
        $this->assertSame(Money::toMinor('6000'), $xfer['out_cost_minor']);

        // Physical verification at main godown finds only 3 pcs instead of 4 => posts STOCK_JOURNAL shortage of ₹3,000
        $ver = $this->inv->recordPhysicalVerification(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $this->mainGodownId,
            '2026-04-15',
            [['item_id' => $item->id, 'counted_qty' => '3']],
        );
        $this->assertNotNull($ver['voucher_id']);

        $summary = $this->inv->getStockSummary($this->companyId);
        $this->assertSame(Money::toMinor('15000'), $summary['total_valuation_minor']); // 5 pcs * 3,000
        $this->assertTrue($summary['items'][0]['below_reorder']); // 5 <= reorder level 5

        $ageing = $this->inv->getStockAgeing($this->companyId, '2026-06-10');
        $this->assertSame(Money::toMinor('15000'), $ageing['total_valuation_minor']);
    }

    public function test_bom_manufacturing_and_job_work_capitalization(): void
    {
        $wood = $this->inv->createItem($this->companyId, 'RM-WOOD', 'Teak Plank', $this->pcsId);
        $bolt = $this->inv->createItem($this->companyId, 'RM-BOLT', 'Steel Bolt', $this->pcsId);
        $desk = $this->inv->createItem($this->companyId, 'FG-DESK', 'Executive Desk', $this->pcsId);

        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $wood->id, '10', Money::toMinor('1000'), '2026-04-01');
        $this->inv->recordInward($this->companyId, $this->branchId, $this->mainGodownId, $bolt->id, '50', Money::toMinor('50'), '2026-04-01');

        $bom = $this->mfg->createBom(
            $this->companyId,
            $desk->id,
            'BOM-DESK',
            'Executive Desk Assembly',
            outputQty: '1',
            overheadCostMinor: Money::toMinor('500'),
            components: [
                ['component_item_id' => $wood->id, 'qty_required' => '2', 'scrap_pct_bps' => 0],
                ['component_item_id' => $bolt->id, 'qty_required' => '4', 'scrap_pct_bps' => 0],
            ],
        );

        // Produce 2 desks: (2*2*1000 + 2*4*50 + 2*500) = 4,000 + 400 + 1,000 = ₹5,400 total => ₹2,700/desk
        $run = $this->mfg->executeProductionRun(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $bom->id,
            $this->mainGodownId,
            $this->mainGodownId,
            '2',
            '2026-04-10',
        );
        $this->assertSame(Money::toMinor('2700'), $run['unit_cost_minor']);

        // Job Work Out/In: issue 2 wood planks (₹2,000) + ₹1,000 labor => 1 finished desk @ ₹3,000
        $jobWorker = $this->parties->createParty($this->companyId, 'VENDOR', 'JW-01', 'Shree Carpenters');
        $jwOrder = $this->mfg->issueForJobWork(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $jobWorker->id,
            $this->mainGodownId,
            $desk->id,
            '1',
            'JW/26-27/001',
            '2026-04-12',
            [['item_id' => $wood->id, 'qty' => '2']],
            laborChargeMinor: Money::toMinor('1000'),
        );
        $closedJw = $this->mfg->receiveFromJobWork($this->companyId, $jwOrder->id, '1', '2026-04-18');
        $this->assertSame('CLOSED', $closedJw->status);

        $tb = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_price_lists_pos_split_tender_and_pipeline_stock_hook(): void
    {
        $vendor = $this->parties->createParty($this->companyId, 'VENDOR', 'V-TECH', 'Tech Supply Co');
        $customer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'C-CORP', 'Corp Buyer');

        $router = $this->inv->createItem(
            $this->companyId,
            'RTR-1',
            'Wi-Fi Router',
            $this->pcsId,
            sellingPriceMinor: Money::toMinor('4000'),
            gstRateBps: 1800,
        );

        $pl = $this->pos->createPriceList($this->companyId, 'WHOLESALE', 'Wholesale', 'WHOLESALE', entries: [
            ['item_id' => $router->id, 'min_qty' => 5, 'unit_price_minor' => Money::toMinor('3500'), 'discount_bps' => 500],
        ]);
        $resolved = $this->pos->resolveItemPrice($this->companyId, $router->id, '6', $pl->id, '2026-04-10');
        $this->assertSame(Money::toMinor('3500'), $resolved['unit_price_minor']);
        $this->assertSame(500, $resolved['discount_bps']);

        // Purchase Bill automatically creates inward FIFO stock lot (10 pcs @ ₹2,500)
        $this->pipeline->createDocument(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $vendor->id,
            'PURCHASE_BILL',
            '2026-04-05',
            [[
                'item_id' => $router->id,
                'godown_id' => $this->mainGodownId,
                'description' => 'Wi-Fi Router',
                'quantity' => 10,
                'unit_price_minor' => Money::toMinor('2500'),
                'gst_rate_bps' => 1800,
            ]],
            postImmediately: true,
        );

        // Sales Tax Invoice deducts 3 pcs
        $this->pipeline->createDocument(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $customer->id,
            'TAX_INVOICE',
            '2026-04-08',
            [[
                'item_id' => $router->id,
                'godown_id' => $this->mainGodownId,
                'description' => 'Wi-Fi Router',
                'quantity' => 3,
                'unit_price_minor' => Money::toMinor('4000'),
                'gst_rate_bps' => 1800,
            ]],
            postImmediately: true,
        );

        // Retail POS Session sells 2 pcs @ ₹4,000 inclusive split Cash ₹5,000 + UPI ₹3,000
        $session = $this->pos->openSession($this->companyId, $this->branchId, $this->fyId, $this->mainGodownId, 'POS-01', 'Riya', Money::toMinor('2000'));
        $posInv = $this->pos->createPosBill(
            $this->companyId,
            $session->id,
            '2026-04-10',
            [['item_id' => $router->id, 'quantity' => 2, 'tax_inclusive' => true]],
            [
                ['method' => 'CASH', 'amount_minor' => Money::toMinor('5000')],
                ['method' => 'UPI', 'amount_minor' => Money::toMinor('3000')],
            ],
        );
        $this->assertSame(Money::toMinor('8000'), $posInv->grand_total_minor);
        $this->assertSame(80, $posInv->thermal_payload_json['width_mm']);

        $closed = $this->pos->closeSession($this->companyId, $session->id, Money::toMinor('7000'));
        $this->assertSame(0, $closed->cash_variance_minor); // 2000 open + 5000 cash = 7000

        // Remaining stock: 10 - 3 - 2 = 5 pcs @ ₹2,500 = ₹12,500
        $stockSummary = $this->inv->getStockSummary($this->companyId);
        $this->assertSame(Money::toMinor('12500'), $stockSummary['total_valuation_minor']);

        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId, closingStockMinor: $stockSummary['total_valuation_minor']);
        $this->assertTrue($bs['is_balanced']);
    }

    public function test_phase3_http_api_endpoints(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $itemRes = $this->postJson("/api/v1/companies/{$this->companyId}/items", [
            'sku' => 'API-SKU-1',
            'name' => 'API Stock Item',
            'base_unit_id' => $this->pcsId,
            'selling_price_minor' => Money::toMinor('1000'),
        ]);
        $itemRes->assertCreated();
        $itemId = (int) $itemRes->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/stock/inward", [
            'branch_id' => $this->branchId,
            'godown_id' => $this->mainGodownId,
            'item_id' => $itemId,
            'qty' => '10',
            'unit_cost_minor' => Money::toMinor('600'),
            'movement_date' => '2026-04-01',
        ])->assertCreated();

        $this->getJson("/api/v1/companies/{$this->companyId}/reports/stock-summary")
            ->assertOk()
            ->assertJsonPath('data.total_valuation_minor', Money::toMinor('6000'));
    }
}
