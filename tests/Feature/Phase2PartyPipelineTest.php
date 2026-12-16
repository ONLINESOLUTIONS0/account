<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Exceptions\CreditLimitExceededException;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\InterestService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Parties\Services\RecurringAndPortalService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2PartyPipelineTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private PartyService $parties;

    private CommercialPipelineService $pipeline;

    private BillSettlementService $settlements;

    private InterestService $interest;

    private RecurringAndPortalService $recurringPortal;

    private FinancialReportService $reports;

    private AuditLogService $audit;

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
        $this->settlements = app(BillSettlementService::class);
        $this->interest = app(InterestService::class);
        $this->recurringPortal = app(RecurringAndPortalService::class);
        $this->reports = app(FinancialReportService::class);
        $this->audit = app(AuditLogService::class);

        $boot = $this->org->createCompany(
            code: 'NEXA',
            name: 'Nexa Trading Co',
            stateCode: '27',
            hoGstin: '27AABCN1234E1Z5',
            actor: 'founder',
        );
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
    }

    public function test_party_master_auto_ledger_and_portal_quote_acceptance(): void
    {
        $cust = $this->parties->createParty(
            companyId: $this->companyId,
            partyType: 'CUSTOMER',
            code: 'CUST-A1',
            name: 'Alpha Retailers',
            gstin: '27AAACA1111B1Z9',
            addresses: [[
                'label' => 'HQ',
                'line1' => 'Nariman Point',
                'city' => 'Mumbai',
                'state_code' => '27',
                'is_default_billing' => true,
            ]],
            actor: 'admin',
        );

        $this->assertNotNull($cust->account_id);
        $this->assertSame('AAACA1111B', $cust->pan);
        $this->assertSame('27', $cust->place_of_supply_state);
        $this->assertCount(1, $cust->addresses);

        $quote = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $cust->id,
            docType: 'QUOTE',
            docDate: '2026-04-05',
            lines: [[
                'description' => 'Annual Maintenance Contract',
                'quantity' => 1,
                'unit_price_minor' => Money::toMinor('50000'),
                'gst_rate_bps' => 1800,
            ]],
        );

        $issued = $this->parties->issuePortalToken($this->companyId, $cust->id);
        $overview = $this->recurringPortal->getPortalOverview($issued['token']);
        $this->assertCount(1, $overview['documents']);

        $accepted = $this->recurringPortal->respondToQuote($issued['token'], $quote->id, 'ACCEPTED');
        $this->assertSame('ACCEPTED', $accepted->portal_status);
    }

    public function test_sales_pipeline_partial_conversion_gst_split_and_credit_note(): void
    {
        $intraCust = $this->parties->createParty(
            companyId: $this->companyId,
            partyType: 'CUSTOMER',
            code: 'MUM-01',
            name: 'Mumbai Buyer',
            placeOfSupplyState: '27',
            salesmanCode: 'SM-01',
            routeName: 'West',
        );
        $interCust = $this->parties->createParty(
            companyId: $this->companyId,
            partyType: 'CUSTOMER',
            code: 'DL-01',
            name: 'Delhi Buyer',
            placeOfSupplyState: '07',
        );

        $quote = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $intraCust->id,
            docType: 'QUOTE',
            docDate: '2026-04-02',
            lines: [[
                'description' => 'Server Rack',
                'quantity' => 5,
                'unit_price_minor' => Money::toMinor('10000'),
                'gst_rate_bps' => 1800,
            ]],
        );
        $qLineId = $quote->lines[0]->id;

        // Partial convert 2 of 5 into Sales Order -> Challan -> Tax Invoice
        $so = $this->pipeline->convertDocument(
            $this->companyId,
            $quote->id,
            'SALES_ORDER',
            '2026-04-03',
            lineQuantities: [$qLineId => 2],
        );
        $this->assertSame('PARTIALLY_CONVERTED', $quote->fresh()->status);

        $dc = $this->pipeline->convertDocument($this->companyId, $so->id, 'DELIVERY_CHALLAN', '2026-04-04');
        $inv = $this->pipeline->convertDocument($this->companyId, $dc->id, 'TAX_INVOICE', '2026-04-05', postImmediately: true);

        // Intra-state 18% GST on ₹20,000 => CGST ₹1,800 + SGST ₹1,800 = ₹23,600
        $this->assertSame('POSTED', $inv->status);
        $this->assertSame(Money::toMinor('1800'), $inv->cgst_minor);
        $this->assertSame(Money::toMinor('1800'), $inv->sgst_minor);
        $this->assertSame(0, $inv->igst_minor);
        $this->assertSame(Money::toMinor('23600'), $inv->grand_total_minor);

        // Inter-state Tax-Inclusive Invoice: ₹11,800 inclusive @ 18% => ₹10,000 taxable + ₹1,800 IGST
        $interInv = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $interCust->id,
            docType: 'TAX_INVOICE',
            docDate: '2026-04-06',
            lines: [[
                'description' => 'Inclusive Service',
                'quantity' => 1,
                'unit_price_minor' => Money::toMinor('11800'),
                'gst_rate_bps' => 1800,
            ]],
            isTaxInclusive: true,
            postImmediately: true,
        );
        $this->assertSame(Money::toMinor('10000'), $interInv->taxable_minor);
        $this->assertSame(Money::toMinor('1800'), $interInv->igst_minor);
        $this->assertSame(Money::toMinor('11800'), $interInv->grand_total_minor);

        // Credit Note adjusts partial amount against $inv
        $cn = $this->pipeline->convertDocument(
            $this->companyId,
            $inv->id,
            'CREDIT_NOTE',
            '2026-04-07',
            lineQuantities: [$inv->lines[0]->id => 1],
            postImmediately: true,
        );
        $this->assertSame(Money::toMinor('11800'), $cn->grand_total_minor);
        $this->assertSame(Money::toMinor('11800'), $inv->fresh()->settled_minor);
        $this->assertSame('PARTIALLY_PAID', $inv->fresh()->status);

        $salesmanSummary = $this->settlements->getSalesmanRouteSummary($this->companyId, $this->fyId);
        $this->assertNotEmpty($salesmanSummary);

        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId);
        $this->assertTrue($bs['is_balanced']);
    }

    public function test_purchase_pipeline_rcm_and_msme_43b_h_compliance(): void
    {
        $msmeVendor = $this->parties->createParty(
            companyId: $this->companyId,
            partyType: 'VENDOR',
            code: 'MSME-01',
            name: 'Precision Small Works',
            placeOfSupplyState: '27',
            isMsme: true,
            msmeType: 'MICRO',
            udyamNumber: 'UDYAM-MH-01-0000111',
        );

        $req = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $msmeVendor->id,
            docType: 'PURCHASE_REQ',
            docDate: '2026-04-01',
            lines: [[
                'description' => 'GTA Freight / Subcontract Service',
                'quantity' => 1,
                'unit_price_minor' => Money::toMinor('20000'),
                'gst_rate_bps' => 500,
            ]],
            isReverseCharge: true,
        );

        $po = $this->pipeline->convertDocument($this->companyId, $req->id, 'PURCHASE_ORDER', '2026-04-02');
        $grn = $this->pipeline->convertDocument($this->companyId, $po->id, 'GRN', '2026-04-03');
        $bill = $this->pipeline->convertDocument($this->companyId, $grn->id, 'PURCHASE_BILL', '2026-04-05', postImmediately: true);

        // Under RCM, vendor is only owed taxable ₹20,000 while ₹500 CGST + ₹500 SGST hit RCM Input & Output
        $this->assertSame(Money::toMinor('20000'), $bill->grand_total_minor);
        $this->assertSame(Money::toMinor('500'), $bill->cgst_minor);

        $tb = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertTrue($tb['is_balanced']);

        // 50 days later (2026-05-25) => past 45-day Sec 43B(h) deadline!
        $msme = $this->settlements->getMsmePayablesCompliance($this->companyId, '2026-05-25');
        $this->assertSame(Money::toMinor('20000'), $msme['total_msme_overdue_minor']);
        $this->assertSame('OVERDUE_43B_H', $msme['bills'][0]['compliance_status']);
    }

    public function test_credit_limit_blocking_and_approver_override(): void
    {
        $strictCust = $this->parties->createParty(
            companyId: $this->companyId,
            partyType: 'CUSTOMER',
            code: 'STRICT-1',
            name: 'Strict Credit Buyer',
            creditLimitMinor: Money::toMinor('50000'),
            creditDays: 15,
            creditControlMode: 'BLOCK',
        );

        try {
            $this->pipeline->createDocument(
                companyId: $this->companyId,
                branchId: $this->branchId,
                financialYearId: $this->fyId,
                partyId: $strictCust->id,
                docType: 'TAX_INVOICE',
                docDate: '2026-04-10',
                lines: [[
                    'description' => 'Bulk Order',
                    'quantity' => 1,
                    'unit_price_minor' => Money::toMinor('60000'),
                    'gst_rate_bps' => 1800,
                ]],
                postImmediately: true,
            );
            $this->fail('CreditLimitExceededException expected.');
        } catch (CreditLimitExceededException) {
            $this->addToAssertionCount(1);
        }

        // Approver override permits posting cleanly
        $posted = $this->pipeline->createDocument(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $strictCust->id,
            docType: 'TAX_INVOICE',
            docDate: '2026-04-10',
            lines: [[
                'description' => 'Bulk Order',
                'quantity' => 1,
                'unit_price_minor' => Money::toMinor('60000'),
                'gst_rate_bps' => 1800,
            ]],
            postImmediately: true,
            creditOverrideBy: 'finance_director',
        );
        $this->assertSame('POSTED', $posted->status);
        $this->assertSame('finance_director', $posted->credit_override_by);
    }

    public function test_fifo_bill_settlement_aging_overdue_interest_and_cash_flow(): void
    {
        $cust = $this->parties->createParty(
            companyId: $this->companyId,
            partyType: 'CUSTOMER',
            code: 'INT-01',
            name: 'Interest Test Buyer',
            creditDays: 10,
            interestRateBps: 1800,
            interestMethod: 'SIMPLE',
            graceDays: 0,
        );

        $inv1 = $this->pipeline->createDocument(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $cust->id,
            'TAX_INVOICE',
            '2026-04-01',
            [['description' => 'Lot 1', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('10000'), 'gst_rate_bps' => 1800]],
            postImmediately: true,
        );
        $inv2 = $this->pipeline->createDocument(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            $cust->id,
            'TAX_INVOICE',
            '2026-04-15',
            [['description' => 'Lot 2', 'quantity' => 1, 'unit_price_minor' => Money::toMinor('20000'), 'gst_rate_bps' => 1800]],
            postImmediately: true,
        );

        // Receipt ₹15,000 FIFO settles INV-1 (₹11,800) completely and ₹3,200 on INV-2
        $this->settlements->recordPartyReceiptOrPayment(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            partyId: $cust->id,
            cashOrBankAccountId: $this->accounts['1002'],
            amountMinor: Money::toMinor('15000'),
            settlementDate: '2026-04-20',
            direction: 'RECEIPT',
            autoAllocateFifo: true,
        );

        $this->assertSame('PAID', $inv1->fresh()->status);
        $this->assertSame('PARTIALLY_PAID', $inv2->fresh()->status);
        $this->assertSame(Money::toMinor('3200'), $inv2->fresh()->settled_minor);

        // Aging as of 2026-06-15 => INV-2 due 2026-04-25 => 51 days overdue => 31_60 bucket
        $aging = $this->settlements->getAgingReport($this->companyId, 'CUSTOMER', '2026-06-15');
        $this->assertSame(Money::toMinor('20400'), $aging['summary']['31_60_minor']);

        // Calculate & post overdue interest onto GL
        $charges = $this->interest->calculateForParty($this->companyId, $cust->id, '2026-06-15', postToLedger: true);
        $this->assertCount(1, $charges);
        $this->assertSame('POSTED', $charges[0]->status);
        $this->assertGreaterThan(0, $charges[0]->interest_minor);

        // Verify Indirect Cash Flow reconciles Cash & Bank to the exact paisa
        $cf = $this->reports->getCashFlowIndirect($this->companyId, $this->fyId, '2026-06-15');
        $this->assertTrue($cf['reconciles']);
        $this->assertSame(Money::toMinor('15000'), $cf['closing_cash_and_bank_minor']);

        $check = $this->audit->verifyChain($this->companyId);
        $this->assertTrue($check['valid'], $check['message']);
    }

    public function test_recurring_template_and_phase2_http_api(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $custRes = $this->postJson("/api/v1/companies/{$this->companyId}/parties", [
            'party_type' => 'CUSTOMER',
            'code' => 'SAAS-01',
            'name' => 'SaaS Retainer Client',
            'place_of_supply_state' => '27',
        ]);
        $custRes->assertCreated();
        $partyId = (int) $custRes->json('data.id');

        $tpl = $this->recurringPortal->createTemplate(
            companyId: $this->companyId,
            branchId: $this->branchId,
            financialYearId: $this->fyId,
            templateType: 'TAX_INVOICE',
            code: 'RET-M',
            name: 'Monthly Retainer',
            frequency: 'MONTHLY',
            startDate: '2026-04-01',
            payload: [
                'lines' => [[
                    'description' => 'Monthly Accounting Retainer',
                    'quantity' => 1,
                    'unit_price_minor' => Money::toMinor('10000'),
                    'gst_rate_bps' => 1800,
                ]],
            ],
            partyId: $partyId,
        );

        $runs = $this->recurringPortal->processDueTemplates($this->companyId, '2026-04-01');
        $this->assertCount(1, $runs);
        $this->assertSame('2026-05-01', $tpl->fresh()->next_run_date->format('Y-m-d'));

        $this->getJson("/api/v1/companies/{$this->companyId}/reports/aging?party_type=CUSTOMER&as_of_date=2026-04-15")
            ->assertOk()
            ->assertJsonPath('data.total_outstanding_minor', Money::toMinor('11800'));

        $this->getJson("/api/v1/companies/{$this->companyId}/reports/cash-flow?financial_year_id={$this->fyId}")
            ->assertOk()
            ->assertJsonPath('data.reconciles', true);
    }
}
