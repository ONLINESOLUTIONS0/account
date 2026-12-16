<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4TaxComplianceTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private PartyService $parties;

    private CommercialPipelineService $pipeline;

    private GstReturnService $gst;

    private EInvoiceAndEwayService $einv;

    private TdsTcsService $tds;

    private FinancialReportService $reports;

    private int $companyId;

    private int $branchId;

    private int $fyId;

    /** @var array<string, int> */
    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->parties = app(PartyService::class);
        $this->pipeline = app(CommercialPipelineService::class);
        $this->gst = app(GstReturnService::class);
        $this->einv = app(EInvoiceAndEwayService::class);
        $this->tds = app(TdsTcsService::class);
        $this->reports = app(FinancialReportService::class);

        $boot = $this->org->createCompany(
            code: 'TAXCO',
            name: 'TaxCorp India Pvt Ltd',
            stateCode: '27',
            hoGstin: '27AABCT1234M1Z5',
            actor: 'founder',
        );
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
        $this->tds->seedStandardSections($this->companyId);
    }

    public function test_hsn_rate_slab_history_and_composition_tax(): void
    {
        $this->gst->defineRateSlab($this->companyId, '8471', 'Laptops Old', 1200, '2025-04-01', '2026-03-31');
        $this->gst->defineRateSlab($this->companyId, '8471', 'Laptops New', 1800, '2026-04-01');

        $old = $this->gst->resolveRateByHsn($this->companyId, '8471', '2025-12-01');
        $new = $this->gst->resolveRateByHsn($this->companyId, '8471', '2026-05-01');
        $this->assertSame(1200, $old->gst_rate_bps);
        $this->assertSame(1800, $new->gst_rate_bps);

        $cust = $this->parties->createParty($this->companyId, 'CUSTOMER', 'C-1', 'Walkin Retail', gstRegistrationType: 'CONSUMER');
        $this->pipeline->createDocument(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $cust->id,
            'BILL_OF_SUPPLY',
            '2026-04-10',
            [['description' => 'Exempt Item', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('100000')]],
            postImmediately: true,
        );
        $comp = $this->gst->calculateCompositionTax($this->companyId, $this->branchId, '2026-04-01', '2026-04-30', 100);
        $this->assertSame(Money::toMinor('1000'), $comp['total_composition_tax_minor']);
    }

    public function test_gstr1_gstr3b_and_gstr2b_ims_reconciliation(): void
    {
        $b2bBuyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'B2B-1', 'Registered Buyer', gstin: '27AAACR9999K1Z2');
        $b2csBuyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'UNREG-1', 'Consumer Buyer', gstRegistrationType: 'CONSUMER', placeOfSupplyState: '27');
        $supplier1 = $this->parties->createParty($this->companyId, 'VENDOR', 'SUP-1', 'Compliant Supplier', gstin: '27AAACS1111A1Z1');
        $supplier2 = $this->parties->createParty($this->companyId, 'VENDOR', 'SUP-2', 'Late Supplier', gstin: '27AAACS2222B1Z2');
        $gtaRcm = $this->parties->createParty($this->companyId, 'VENDOR', 'GTA-1', 'Highway Transport', gstRegistrationType: 'UNREGISTERED');

        // Sales: B2B ₹1,00,000 + 18% GST & B2CS ₹10,000 + 18% GST
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $b2bBuyer->id, 'TAX_INVOICE', '2026-04-05', [
            ['description' => 'Server', 'hsn_sac' => '8471', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('100000'), 'gst_rate_bps' => 1800],
        ], postImmediately: true);
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $b2csBuyer->id, 'TAX_INVOICE', '2026-04-06', [
            ['description' => 'Mouse', 'hsn_sac' => '8471', 'quantity' => 10, 'unit_price_minor' => Money::toMinor('1000'), 'gst_rate_bps' => 1800],
        ], postImmediately: true);

        // Purchases: SUP-1 ₹50,000 + 18%, SUP-2 ₹20,000 + 18%, GTA RCM ₹10,000 @ 5%
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $supplier1->id, 'PURCHASE_BILL', '2026-04-03', [
            ['description' => 'Parts', 'hsn_sac' => '8473', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('50000'), 'gst_rate_bps' => 1800],
        ], referenceNo: 'S1/001', postImmediately: true);
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $supplier2->id, 'PURCHASE_BILL', '2026-04-04', [
            ['description' => 'Cables', 'hsn_sac' => '8544', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('20000'), 'gst_rate_bps' => 1800],
        ], referenceNo: 'S2/009', postImmediately: true);
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $gtaRcm->id, 'PURCHASE_BILL', '2026-04-07', [
            ['description' => 'Freight RCM', 'hsn_sac' => '9965', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('10000'), 'gst_rate_bps' => 500],
        ], isReverseCharge: true, postImmediately: true);

        // GSTR-1 Verification
        $gstr1 = $this->gst->generateGstr1($this->companyId, $this->branchId, '2026-04-01', '2026-04-30', '042026');
        $this->assertCount(1, $gstr1['b2b']);
        $this->assertCount(1, $gstr1['b2cs']);
        $this->assertSame('8471', $gstr1['hsn']['data'][0]['hsn_sc']);
        $this->assertSame(110000.0, $gstr1['hsn']['data'][0]['txval']);

        // GSTR-3B Verification: Outward tax = 19,800 + RCM 500 = 20,300; ITC = 9,000 + 3,600 + RCM 500 = 13,100; Net Cash = 7,200
        $gstr3b = $this->gst->generateGstr3b($this->companyId, $this->branchId, '2026-04-01', '2026-04-30', '042026');
        $this->assertSame(Money::toMinor('110000'), $gstr3b['sup_details']['3_1_a_outward_taxable']['txval_minor']);
        $this->assertSame(Money::toMinor('500'), $gstr3b['sup_details']['3_1_d_inward_rcm']['cgst_minor'] + $gstr3b['sup_details']['3_1_d_inward_rcm']['sgst_minor']);
        $this->assertSame(Money::toMinor('13100'), $gstr3b['net_tax_summary']['eligible_itc_total_minor']);
        $this->assertSame(Money::toMinor('7200'), $gstr3b['net_tax_summary']['net_cash_payable_minor']);

        // GSTR-2B Import: S1/001 matches, phantom S3/999 missing in books, S2/009 missing in 2B
        $imported = $this->gst->importGstr2b($this->companyId, $this->branchId, '042026', [
            [
                'supplier_gstin' => '27AAACS1111A1Z1',
                'invoice_no' => 'S1/001',
                'invoice_date' => '2026-04-03',
                'invoice_value_minor' => Money::toMinor('59000'),
                'taxable_minor' => Money::toMinor('50000'),
                'cgst_minor' => Money::toMinor('4500'),
                'sgst_minor' => Money::toMinor('4500'),
            ],
            [
                'supplier_gstin' => '27AAACX9999X1Z9',
                'invoice_no' => 'S3/999',
                'invoice_date' => '2026-04-08',
                'invoice_value_minor' => Money::toMinor('11800'),
                'taxable_minor' => Money::toMinor('10000'),
                'cgst_minor' => Money::toMinor('900'),
                'sgst_minor' => Money::toMinor('900'),
            ],
        ]);

        $recon = $this->gst->reconcileGstr2b($this->companyId, $this->branchId, '042026', '2026-04-01', '2026-04-30');
        $this->assertSame(1, $recon['summary']['matched']);
        $this->assertSame(1, $recon['summary']['missing_in_books']);
        $this->assertSame(1, $recon['summary']['missing_in_2b']);

        $rejected = $this->gst->setImsAction($this->companyId, $imported[1]->id, 'REJECTED');
        $this->assertSame('REJECTED', $rejected->ims_action);
        $this->assertFalse($rejected->itc_eligible);
    }

    public function test_einvoice_irn_and_eway_bill_generation(): void
    {
        $buyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'BUY-E', 'B2B Enterprise', gstin: '29AAACB1234L1Z4', placeOfSupplyState: '29');
        $inv = $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $buyer->id, 'TAX_INVOICE', '2026-04-10', [
            ['description' => 'Industrial Motor', 'hsn_sac' => '8501', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('60000'), 'gst_rate_bps' => 1800],
        ], postImmediately: true);

        $einv = $this->einv->generateEInvoice($this->companyId, $inv->id, 'accountant');
        $this->assertSame(64, strlen($einv->irn));
        $this->assertSame('1.1', $einv->nic_payload_json['Version']);
        $this->assertSame('27AABCT1234M1Z5', $einv->nic_payload_json['SellerDtls']['Gstin']);

        $ewb = $this->einv->generateEWayBill($this->companyId, $inv->id, 'MH01AB1234', 350, 'ROAD');
        $this->assertSame('MH01AB1234', $ewb->vehicle_no);
        $this->assertSame(2, (int) round($ewb->ewb_date->diffInDays($ewb->valid_until)));

        $cancelled = $this->einv->cancelEInvoice($this->companyId, $inv->id, 'Wrong buyer address');
        $this->assertSame('CANCELLED', $cancelled->status);
    }

    public function test_tds_pan_entity_rates_challan_26q_and_clause44(): void
    {
        $indContractor = $this->parties->createParty($this->companyId, 'VENDOR', 'IND-1', 'Ramesh Contractor', pan: 'ABCDE1234P'); // 4th char E != P wait: fix PAN!
        $indContractor->pan = 'ABCPK1234A'; // 4th char 'P' = Individual => 194C = 1%
        $indContractor->save();

        $compContractor = $this->parties->createParty($this->companyId, 'VENDOR', 'CMP-1', 'Apex Infra Ltd', pan: 'AABCA1234C'); // 4th char 'C' = Company => 194C = 2%
        $noPanVendor = $this->parties->createParty($this->companyId, 'VENDOR', 'NOPAN', 'Unregistered Guy'); // No PAN => Sec 206AA = 20%

        // Below threshold ₹25,000 single & ₹1,00,000 annual returns null when enforcing threshold
        $below = $this->tds->deductTdsOrCollectTcs($this->companyId, $this->branchId, $this->fyId, $indContractor->id, '194C', Money::toMinor('25000'), '2026-04-05');
        $this->assertNull($below);

        // ₹50,000 => 1% = ₹500
        $e1 = $this->tds->deductTdsOrCollectTcs($this->companyId, $this->branchId, $this->fyId, $indContractor->id, '194C', Money::toMinor('50000'), '2026-04-10');
        $this->assertSame(100, $e1->applied_rate_bps);
        $this->assertSame(Money::toMinor('500'), $e1->tax_minor);

        // Company ₹50,000 => 2% = ₹1,000
        $e2 = $this->tds->deductTdsOrCollectTcs($this->companyId, $this->branchId, $this->fyId, $compContractor->id, '194C', Money::toMinor('50000'), '2026-04-11');
        $this->assertSame(200, $e2->applied_rate_bps);
        $this->assertSame(Money::toMinor('1000'), $e2->tax_minor);

        // No PAN ₹40,000 => 20% = ₹8,000
        $e3 = $this->tds->deductTdsOrCollectTcs($this->companyId, $this->branchId, $this->fyId, $noPanVendor->id, '194C', Money::toMinor('40000'), '2026-04-12');
        $this->assertSame(2000, $e3->applied_rate_bps);
        $this->assertSame(Money::toMinor('8000'), $e3->tax_minor);

        // Pay ITNS 281 Challan for e1 + e2 (₹1,500)
        $challan = $this->tds->recordChallanPayment(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            'CHL-281-01',
            '0510002',
            '2026-05-05',
            '194C',
            [$e1->id, $e2->id],
            $this->accounts['1002'],
        );
        $this->assertSame(Money::toMinor('1500'), $challan->tax_amount_minor);
        $this->assertSame('DEPOSITED', $e1->fresh()->status);

        // Form 26Q Q1 Summary
        $q1 = $this->tds->generateForm26qSummary($this->companyId, $this->fyId, 'Q1');
        $this->assertSame(Money::toMinor('9500'), $q1['total_tds_deducted_minor']);
        $this->assertSame(Money::toMinor('1500'), $q1['total_tds_deposited_minor']);

        // Tax Audit Clause 44 check
        $regV = $this->parties->createParty($this->companyId, 'VENDOR', 'REG-V', 'Regular GST Vendor', gstin: '27AAACR4444A1Z1');
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $regV->id, 'PURCHASE_BILL', '2026-04-15', [
            ['description' => 'Supplies', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('30000'), 'gst_rate_bps' => 1800],
        ], postImmediately: true);
        $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $noPanVendor->id, 'PURCHASE_BILL', '2026-04-16', [
            ['description' => 'Misc Expense', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('5000'), 'gst_rate_bps' => 0],
        ], postImmediately: true);

        $c44 = $this->tds->getTaxAuditClause44Report($this->companyId, $this->fyId);
        $this->assertSame(Money::toMinor('30000'), $c44['registered_other_minor']);
        $this->assertSame(Money::toMinor('5000'), $c44['unregistered_minor']);

        $tb = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_phase4_http_api_endpoints(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $buyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'API-B', 'API GST Buyer', gstin: '27AAACA8888N1Z2');
        $inv = $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $buyer->id, 'TAX_INVOICE', '2026-04-10', [
            ['description' => 'Consulting', 'hsn_sac' => '9983', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('80000'), 'gst_rate_bps' => 1800],
        ], postImmediately: true);

        $this->postJson("/api/v1/companies/{$this->companyId}/documents/{$inv->id}/einvoice")
            ->assertCreated()
            ->assertJsonPath('data.status', 'GENERATED');

        $this->getJson("/api/v1/companies/{$this->companyId}/tax/gstr1?branch_id={$this->branchId}&from_date=2026-04-01&to_date=2026-04-30&return_period=042026")
            ->assertOk()
            ->assertJsonPath('data.b2b.0.ctin', '27AAACA8888N1Z2');

        $this->getJson("/api/v1/companies/{$this->companyId}/tax/gstr3b?branch_id={$this->branchId}&from_date=2026-04-01&to_date=2026-04-30&return_period=042026")
            ->assertOk()
            ->assertJsonPath('data.sup_details.3_1_a_outward_taxable.txval_minor', Money::toMinor('80000'));
    }
}
