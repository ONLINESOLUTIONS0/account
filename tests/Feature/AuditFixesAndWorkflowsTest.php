<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Consolidation\Models\CompanyGroup;
use App\Domains\Consolidation\Services\ConsolidationService;
use App\Domains\Governance\Models\ApprovalRequest;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Integrations\Services\DpiAndMessagingService;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\ItemBatch;
use App\Domains\Inventory\Models\PosInvoice;
use App\Domains\Inventory\Models\PosSession;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Parties\Services\RecurringAndPortalService;
use App\Domains\Taxation\Models\EwayBill;
use App\Domains\Taxation\Models\Gstr2bEntry;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditFixesAndWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = app(OrganizationService::class);
    }

    public function test_timezone_and_upi_webhook_secret_fail_closed(): void
    {
        $this->assertSame('Asia/Kolkata', config('app.timezone'));

        $boot = $this->org->createCompany(code: 'SEC1', name: 'Sec Alpha', stateCode: '27', hoGstin: '27AABCS1111A1Z5', actor: 'seed');
        config(['services.upi_pg.webhook_secret' => '']);

        $this->expectException(AccountingValidationException::class);
        $this->expectExceptionMessage('webhook secret is not configured');

        app(DpiAndMessagingService::class)->handleUpiGatewayWebhook(
            companyId: $boot['company']->id,
            rawBody: '{}',
            signatureHeader: 'deadbeef',
            payload: [],
        );
    }

    public function test_consolidation_group_and_intercompany_idor_and_member_company_id(): void
    {
        $bootA = $this->org->createCompany(code: 'CONA', name: 'Alpha Holding', stateCode: '27', hoGstin: '27AABCA1111A1Z5', actor: 'seed');
        $bootSub = $this->org->createCompany(code: 'CONS', name: 'Alpha Sub', stateCode: '29', hoGstin: '29AABCA2222B1Z5', actor: 'seed');
        $bootB = $this->org->createCompany(code: 'CONB', name: 'Beta Rival', stateCode: '07', hoGstin: '07AABCB3333C1Z5', actor: 'seed');

        $userA = User::factory()->create(['email' => 'alpha@group.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($bootA['company']->id, $userA->id, $userA->email, 'ADMIN', $bootA['branch']->id, actor: 'seed');
        $this->org->attachUserToCompany($bootSub['company']->id, $userA->id, $userA->email, 'ADMIN', $bootSub['branch']->id, actor: 'seed');

        $userB = User::factory()->create(['email' => 'beta@rival.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($bootB['company']->id, $userB->id, $userB->email, 'ADMIN', $bootB['branch']->id, actor: 'seed');

        // User B creates rival group
        $consolidation = app(ConsolidationService::class);
        $groupB = $consolidation->createGroup('GRPB', 'Beta Group');
        $consolidation->addMember($groupB->id, $bootB['company']->id, 'PARENT', 10000);

        // User A cannot view or mutate User B's consolidation group
        Sanctum::actingAs($userA);
        $this->getJson("/api/v1/consolidation/groups/{$groupB->id}/statements")->assertStatus(403);
        $this->postJson("/api/v1/consolidation/groups/{$groupB->id}/members", [
            'company_id' => $bootA['company']->id,
            'role' => 'SUBSIDIARY',
        ])->assertStatus(403);

        // Web flow: User A creates group & adds subsidiary via member_company_id without hitting TenantScope mismatch
        $this->actingAs($userA);
        $this->post('/pro/consolidation/groups', ['code' => 'GRPA', 'name' => 'Alpha Group'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $groupA = CompanyGroup::query()->where('code', 'GRPA')->firstOrFail();

        $this->post('/pro/consolidation/members', [
            'group_id' => $groupA->id,
            'member_company_id' => $bootA['company']->id,
            'role' => 'PARENT',
            'ownership_bps' => '10000',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/pro/consolidation/members', [
            'group_id' => $groupA->id,
            'member_company_id' => $bootSub['company']->id,
            'role' => 'SUBSIDIARY',
            'ownership_bps' => '10000',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Intercompany rejects same company seller & buyer
        $this->post('/pro/consolidation/intercompany', [
            'group_id' => $groupA->id,
            'seller_company_id' => $bootA['company']->id,
            'buyer_company_id' => $bootA['company']->id,
            'amount' => '1000',
            'txn_date' => '2026-04-15',
        ])->assertSessionHasErrors('buyer_company_id');
    }

    public function test_maker_checker_actor_spoofing_and_foreign_entity_guards(): void
    {
        $bootA = $this->org->createCompany(code: 'MKCA', name: 'Maker Checker A', stateCode: '27', hoGstin: '27AABCM1111A1Z5', actor: 'seed');
        $bootB = $this->org->createCompany(code: 'MKCB', name: 'Foreign Entity B', stateCode: '29', hoGstin: '29AABCF2222B1Z5', actor: 'seed');

        $partyB = app(PartyService::class)->createParty($bootB['company']->id, 'CUSTOMER', 'PB1', 'Foreign Buyer');
        $foreignDoc = app(CommercialPipelineService::class)->createDocument(
            companyId: $bootB['company']->id,
            branchId: $bootB['branch']->id,
            financialYearId: $bootB['financial_year']->id,
            partyId: $partyB->id,
            docType: 'QUOTE',
            docDate: '2026-04-10',
            lines: [['description' => 'Foreign Quote', 'quantity' => '1', 'unit_price_minor' => 500000, 'gst_rate_bps' => 1800]],
        );

        $maker = User::factory()->create(['email' => 'maker@a.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($bootA['company']->id, $maker->id, $maker->email, 'ACCOUNTANT', $bootA['branch']->id, actor: 'seed');

        $approver = User::factory()->create(['email' => 'approver@a.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($bootA['company']->id, $approver->id, $approver->email, 'APPROVER', $bootA['branch']->id, actor: 'seed');

        $partyA = app(PartyService::class)->createParty($bootA['company']->id, 'CUSTOMER', 'PA1', 'Local Buyer');
        $docA = app(CommercialPipelineService::class)->createDocument(
            companyId: $bootA['company']->id,
            branchId: $bootA['branch']->id,
            financialYearId: $bootA['financial_year']->id,
            partyId: $partyA->id,
            docType: 'QUOTE',
            docDate: '2026-04-10',
            lines: [['description' => 'Local Quote', 'quantity' => '1', 'unit_price_minor' => 500000, 'gst_rate_bps' => 1800]],
        );

        Sanctum::actingAs($maker);

        // Foreign entity ID must be rejected
        $this->postJson("/api/v1/companies/{$bootA['company']->id}/approvals/requests", [
            'entity_type' => 'COMMERCIAL_DOCUMENT',
            'entity_id' => $foreignDoc->id,
            'amount_minor' => 500000,
        ])->assertStatus(404);

        // Spoofed requested_by must be ignored in favor of authenticated actor email
        $res = $this->postJson("/api/v1/companies/{$bootA['company']->id}/approvals/requests", [
            'entity_type' => 'COMMERCIAL_DOCUMENT',
            'entity_id' => $docA->id,
            'amount_minor' => 500000,
            'requested_by' => 'spoofed.boss@a.local',
        ])->assertStatus(201);
        $reqId = (int) $res->json('data.id');
        $this->assertSame('maker@a.local', ApprovalRequest::query()->findOrFail($reqId)->requested_by);

        // Checker review also ignores spoofed reviewer_actor
        Sanctum::actingAs($approver);
        $this->postJson("/api/v1/companies/{$bootA['company']->id}/approvals/requests/{$reqId}/review", [
            'decision' => 'APPROVED',
            'reviewer_actor' => 'spoofed.checker@a.local',
        ])->assertOk();
        $this->assertSame('approver@a.local', ApprovalRequest::query()->findOrFail($reqId)->reviewed_by);
    }

    public function test_service_layer_foreign_company_checks_and_custom_tier(): void
    {
        $bootA = $this->org->createCompany(code: 'SVCA', name: 'Service Alpha', stateCode: '27', hoGstin: '27AABCS1111A1Z5', actor: 'seed');
        $bootB = $this->org->createCompany(code: 'SVCB', name: 'Service Beta', stateCode: '29', hoGstin: '29AABCS2222B1Z5', actor: 'seed');

        $inv = app(InventoryService::class);
        $unitA1 = $inv->createUnit($bootA['company']->id, 'BOX', 'Box');
        $unitA2 = $inv->createUnit($bootA['company']->id, 'PCS', 'Pieces');
        $unitB = $inv->createUnit($bootB['company']->id, 'KG', 'Kilogram');

        $itemB = $inv->createItem($bootB['company']->id, 'SKU-B', 'Foreign Item', $unitB->id, sellingPriceMinor: 10000);
        $itemA = $inv->createItem($bootA['company']->id, 'SKU-A', 'Local Item', $unitA2->id, sellingPriceMinor: 10000);

        // Custom tier price list succeeds for local item
        $pl = app(PricingAndPosService::class)->createPriceList(
            companyId: $bootA['company']->id,
            code: 'PL-VIP-CUST',
            name: 'Custom Tier',
            tier: 'CUSTOM',
            effectiveFrom: '2026-04-01',
            effectiveTo: null,
            entries: [['item_id' => $itemA->id, 'unit_price_minor' => 9500]],
        );
        $this->assertSame('CUSTOM', $pl->tier);

        // Foreign unit in addUnitConversion throws ModelNotFoundException
        $thrown = false;
        try {
            $inv->addUnitConversion($bootA['company']->id, $unitA1->id, $unitB->id, '10');
        } catch (ModelNotFoundException) {
            $thrown = true;
        }
        $this->assertTrue($thrown);

        // Foreign party in TdsTcsService throws ModelNotFoundException
        app(TdsTcsService::class)->seedStandardSections($bootA['company']->id);
        $foreignParty = app(PartyService::class)->createParty($bootB['company']->id, 'VENDOR', 'VB', 'Foreign Vendor', pan: 'AABCV1111C');

        $tdsThrown = false;
        try {
            app(TdsTcsService::class)->addLowerCertificate(
                companyId: $bootA['company']->id,
                partyId: $foreignParty->id,
                sectionCode: '194J',
                certificateNo: 'F13-1',
                approvedRateBps: 150,
                validFrom: '2026-04-01',
                validTo: '2027-03-31',
                limitMinor: 1000000,
            );
        } catch (ModelNotFoundException) {
            $tdsThrown = true;
        }
        $this->assertTrue($tdsThrown);

        // Price list with foreign item throws ModelNotFoundException
        $plThrown = false;
        try {
            app(PricingAndPosService::class)->createPriceList(
                companyId: $bootA['company']->id,
                code: 'PL-BAD',
                name: 'Bad List',
                tier: 'RETAIL',
                effectiveFrom: '2026-04-01',
                effectiveTo: null,
                entries: [['item_id' => $itemB->id, 'unit_price_minor' => 9500]],
            );
        } catch (ModelNotFoundException) {
            $plThrown = true;
        }
        $this->assertTrue($plThrown);
    }

    public function test_pro_document_stock_deduction_draft_edit_cancel_and_partial_conversion(): void
    {
        $boot = $this->org->createCompany(code: 'DOCW', name: 'Doc Workflows Ltd', stateCode: '27', hoGstin: '27AABCD1111A1Z5', actor: 'seed');
        $companyId = $boot['company']->id;
        $branchId = $boot['branch']->id;
        $fyId = $boot['financial_year']->id;

        $admin = User::factory()->create(['email' => 'admin@docw.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $admin->id, $admin->email, 'ADMIN', $branchId, actor: 'seed');
        $this->actingAs($admin);

        $inv = app(InventoryService::class);
        $unit = $inv->createUnit($companyId, 'NOS', 'Numbers');
        $godown = $inv->createGodown($companyId, $branchId, 'MAIN', 'Main Warehouse', isDefault: true);
        $item = $inv->createItem($companyId, 'WIDGET-1', 'Smart Widget', $unit->id, sellingPriceMinor: 50000, gstRateBps: 1800);
        $inv->recordInward($companyId, $branchId, $godown->id, $item->id, '10', 30000, '2026-04-01', 'OPENING');

        $customer = app(PartyService::class)->createParty($companyId, 'CUSTOMER', 'CUSTW', 'Widget Buyer', gstin: '27AABCB4444D1Z5', placeOfSupplyState: '27');

        // 1. Create Quote with catalog item, edit draft quantity, and partial-convert to SO
        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $customer->id,
            'doc_type' => 'QUOTE',
            'doc_date' => '2026-04-10',
            'post_immediately' => false,
            'lines' => [
                ['item_id' => $item->id, 'description' => $item->name, 'quantity' => '4', 'unit_price' => '500', 'gst_rate_pct' => '18', 'hsn_sac' => '8471'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $quote = CommercialDocument::query()->where('company_id', $companyId)->where('doc_type', 'QUOTE')->with('lines')->firstOrFail();
        $this->assertSame('OPEN', $quote->status);

        // Update Draft Quote from 4 -> 6 qty
        $this->post("/documents/{$quote->id}/update", [
            'doc_date' => '2026-04-11',
            'notes' => 'Revised qty to 6',
            'lines' => [
                ['item_id' => $item->id, 'description' => $item->name, 'quantity' => '6', 'unit_price' => '500', 'gst_rate_pct' => '18', 'hsn_sac' => '8471'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $quote->refresh()->load('lines');
        $srcLine = $quote->lines->firstOrFail();
        $this->assertSame(0, bccomp('6.000000', (string) $srcLine->quantity, 6));
        $this->assertSame(Money::toMinor('3540.00'), $quote->grand_total_minor);

        // Partial conversion of 2 out of 6 qty -> Quote stays OPEN (remaining 4)
        $this->post("/documents/{$quote->id}/convert", [
            'company_id' => $companyId,
            'target_doc_type' => 'SALES_ORDER',
            'doc_date' => '2026-04-12',
            'line_quantities' => [$srcLine->id => '2'],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('PARTIALLY_CONVERTED', $quote->fresh()->status);
        $this->assertSame('2.000000', (string) $srcLine->fresh()->converted_quantity);

        // Convert remaining 4 -> Quote marks CONVERTED
        $this->post("/documents/{$quote->id}/convert", [
            'company_id' => $companyId,
            'target_doc_type' => 'SALES_ORDER',
            'doc_date' => '2026-04-13',
            'line_quantities' => [$srcLine->id => '4'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('CONVERTED', $quote->fresh()->status);

        // 2. Draft cancellation
        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $customer->id,
            'doc_type' => 'TAX_INVOICE',
            'doc_date' => '2026-04-14',
            'post_immediately' => false,
            'lines' => [['description' => 'Draft to cancel', 'quantity' => '1', 'unit_price' => '100', 'gst_rate_pct' => '18']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $draftInv = CommercialDocument::query()->where('company_id', $companyId)->where('status', 'DRAFT')->latest('id')->firstOrFail();

        $this->post("/documents/{$draftInv->id}/cancel", ['reason' => 'Duplicate entry'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('CANCELLED', $draftInv->fresh()->status);

        // 3. Direct Tax Invoice with item_id & omitted godown_id deducts default godown inventory (10 - 3 = 7)
        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $customer->id,
            'doc_type' => 'TAX_INVOICE',
            'doc_date' => '2026-04-15',
            'post_immediately' => true,
            'lines' => [
                ['item_id' => $item->id, 'description' => $item->name, 'quantity' => '3', 'unit_price' => '500', 'gst_rate_pct' => '18', 'hsn_sac' => '8471'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $postedInv = CommercialDocument::query()->where('company_id', $companyId)->where('status', 'POSTED')->latest('id')->firstOrFail();
        $remaining = (string) StockCostLot::query()
            ->where('company_id', $companyId)
            ->where('item_id', $item->id)
            ->sum('remaining_qty');
        $this->assertSame(0, bccomp('7.000000', $remaining, 6));

        // 4. Print endpoint serves raw HTML by default and JSON when asked
        $htmlResp = $this->get("/documents/{$postedInv->id}/print")->assertOk();
        $this->assertStringContainsString('text/html', (string) $htmlResp->headers->get('Content-Type'));
        $htmlResp->assertSee($postedInv->doc_no);

        $this->getJson("/documents/{$postedInv->id}/print")
            ->assertOk()
            ->assertJsonStructure(['data' => ['html', 'doc_no']]);
    }

    public function test_credit_override_rbac_ewb_part_b_gstr2b_toggle_cheque_deposit_portal_and_csv_exports(): void
    {
        $boot = $this->org->createCompany(code: 'WORK', name: 'Workflows Ltd', stateCode: '27', hoGstin: '27AABCW1111A1Z5', actor: 'seed');
        $companyId = $boot['company']->id;
        $branchId = $boot['branch']->id;
        $fyId = $boot['financial_year']->id;

        $accountant = User::factory()->create(['email' => 'acc@work.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $accountant->id, $accountant->email, 'ACCOUNTANT', $branchId, actor: 'seed');

        $admin = User::factory()->create(['email' => 'admin@work.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $admin->id, $admin->email, 'ADMIN', $branchId, actor: 'seed');

        $partySvc = app(PartyService::class);
        $blockedCustomer = $partySvc->createParty(
            companyId: $companyId,
            partyType: 'CUSTOMER',
            code: 'BLK1',
            name: 'Blocked Limit Buyer',
            gstin: '27AABCW9999B1Z5',
            creditLimitMinor: Money::toMinor('100'),
            creditControlMode: 'BLOCK',
            placeOfSupplyState: '27',
        );

        // Accountant cannot bypass credit limit with credit_override=true
        $this->actingAs($accountant);
        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $blockedCustomer->id,
            'doc_type' => 'TAX_INVOICE',
            'doc_date' => '2026-04-12',
            'credit_override' => true,
            'post_immediately' => true,
            'lines' => [['description' => 'Over limit', 'quantity' => '1', 'unit_price' => '500', 'gst_rate_pct' => '18']],
        ])->assertSessionHasErrors('document');

        // Admin (with parties.override_credit) can override and post
        $this->actingAs($admin);
        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $blockedCustomer->id,
            'doc_type' => 'TAX_INVOICE',
            'doc_date' => '2026-04-12',
            'credit_override' => true,
            'post_immediately' => true,
            'lines' => [['description' => 'Approved Over Limit', 'quantity' => '1', 'unit_price' => '500', 'gst_rate_pct' => '18']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $inv = CommercialDocument::query()->where('company_id', $companyId)->latest('id')->firstOrFail();

        // E-Way Bill -> Part-B vehicle update -> Cancel EWB
        $this->post("/documents/{$inv->id}/ewaybill", [
            'company_id' => $companyId,
            'vehicle_no' => 'MH12AB1111',
            'distance_km' => 120,
            'transport_mode' => 'ROAD',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $ewb = EwayBill::query()->where('document_id', $inv->id)->firstOrFail();

        $this->post("/eway-bills/{$ewb->id}/part-b", [
            'vehicle_no' => 'MH14CD9999',
            'transport_mode' => 'ROAD',
            'reason' => 'Breakdown vehicle switch',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('MH14CD9999', $ewb->fresh()->vehicle_no);

        $this->post("/eway-bills/{$ewb->id}/cancel", ['reason' => 'Cancelled dispatch'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('CANCELLED', $ewb->fresh()->status);

        // GSTR-2B import, reconcile flash count, & toggle ITC eligibility
        $this->post('/tax/gstr2b/import', [
            'company_id' => $companyId,
            'return_period' => '042026',
            'entries_json' => json_encode([[
                'supplier_gstin' => '27AABCS8888E1Z5',
                'invoice_no' => 'SUP-55',
                'invoice_date' => '2026-04-12',
                'invoice_value_minor' => 118000,
                'taxable_minor' => 100000,
                'cgst_minor' => 9000,
                'sgst_minor' => 9000,
            ]]),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $entry2b = Gstr2bEntry::query()->where('company_id', $companyId)->firstOrFail();
        $wasEligible = (bool) $entry2b->itc_eligible;

        $this->post("/tax/gstr2b/{$entry2b->id}/toggle-itc")
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(! $wasEligible, (bool) $entry2b->fresh()->itc_eligible);

        $this->post('/tax/gstr2b/reconcile', [
            'company_id' => $companyId,
            'return_period' => '042026',
            'from_date' => '2026-04-01',
            'to_date' => '2027-03-31',
        ])->assertRedirect()->assertSessionHas('flash');

        // Cheque deposit & clearing lifecycle (including PDC GL posting when deposited then cleared)
        $bankLedgerId = (int) $boot['accounts']['1002'];
        $this->post('/bank/accounts', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'bank_name' => 'SBI Current',
            'account_number' => '3011223344',
            'account_id' => $bankLedgerId,
            'account_type' => 'CURRENT',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $bankAcc = BankAccount::query()->where('company_id', $companyId)->firstOrFail();

        $this->post('/cheques', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'bank_account_id' => $bankAcc->id,
            'direction' => 'RECEIVED',
            'payee_or_drawer_name' => 'Blocked Limit Buyer',
            'party_id' => $blockedCustomer->id,
            'amount' => '150.00',
            'cheque_no' => 'PDC-901',
            'cheque_date' => '2026-04-20',
            'issue_or_receive_date' => '2026-04-12',
            'is_pdc' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $pdc = ChequeInstrument::query()->where('company_id', $companyId)->firstOrFail();
        $this->assertSame('PDC_HOLD', $pdc->status);

        $this->post("/cheques/{$pdc->id}/deposit", ['deposit_date' => '2026-04-20'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('DEPOSITED', $pdc->fresh()->status);

        $this->post("/cheques/{$pdc->id}/clear", [
            'company_id' => $companyId,
            'clear_date' => '2026-04-22',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $pdc->refresh();
        $this->assertSame('CLEARED', $pdc->status);
        $this->assertNotNull($pdc->clearing_voucher_id);

        // Portal overview returns can_accept_quotes
        $token = $partySvc->issuePortalToken($companyId, $blockedCustomer->id, canAcceptQuotes: false);
        $overview = app(RecurringAndPortalService::class)->getPortalOverview($token['token']);
        $this->assertArrayHasKey('can_accept_quotes', $overview);
        $this->assertFalse($overview['can_accept_quotes']);

        // CSV Report exports
        foreach (['daybook', 'trial', 'pnl', 'bs', 'aging', 'stock', 'form26q'] as $type) {
            $resp = $this->get("/pro/reports/export/{$type}")->assertOk();
            $this->assertStringContainsString('text/csv', (string) $resp->headers->get('Content-Type'));
        }
    }

    public function test_pos_counter_price_list_discounts_drawer_cash_and_returns(): void
    {
        $boot = $this->org->createCompany(code: 'POS2', name: 'POS Store Ltd', stateCode: '27', hoGstin: '27AABCP8888E1Z5', actor: 'seed');
        $companyId = $boot['company']->id;
        $branchId = $boot['branch']->id;
        $fyId = $boot['financial_year']->id;

        $cashier = User::factory()->create(['email' => 'cashier@pos2.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $cashier->id, $cashier->email, 'ADMIN', $branchId, actor: 'seed');
        $this->actingAs($cashier);

        $inv = app(InventoryService::class);
        $unit = $inv->createUnit($companyId, 'PCS', 'Pieces');
        $godown = $inv->createGodown($companyId, $branchId, 'POS-GDN', 'Front Store', isDefault: true);
        $item = $inv->createItem($companyId, 'TEE-1', 'Cotton T-Shirt', $unit->id, sellingPriceMinor: 118000, gstRateBps: 1800);
        $inv->recordInward($companyId, $branchId, $godown->id, $item->id, '10', 60000, '2026-04-01', 'OPENING');

        $posSvc = app(PricingAndPosService::class);
        $pl = $posSvc->createPriceList(
            companyId: $companyId,
            code: 'PL-WHL',
            name: 'Wholesale Counter Tier',
            tier: 'WHOLESALE',
            effectiveFrom: '2026-04-01',
            effectiveTo: null,
            entries: [['item_id' => $item->id, 'unit_price_minor' => 100000, 'min_qty' => '2']],
        );

        // Open counter shift CTR-2 with 2000.00 float
        $this->post('/pos/sessions/open', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'godown_id' => $godown->id,
            'counter_code' => 'CTR-2',
            'opening_cash' => '2000.00',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $session = PosSession::query()->where('company_id', $companyId)->latest('id')->firstOrFail();
        $this->assertSame(200000, $session->opening_cash_minor);

        // Verify /pos renders new props cleanly
        $this->get('/pos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pos/OfflinePos')
                ->where('posSession.counter_code', 'CTR-2')
                ->has('priceLists', 1)
                ->has('catalog', 1)
                ->where('catalog.0.allow_negative_stock', false)
            );

        // Checkout 2 qty resolved from wholesale tier (2 * 1000 = 2000) with 10% cashier discount (net = 1800)
        $this->post('/pos/sync-offline', [
            'company_id' => $companyId,
            'bills' => [[
                'idempotency_key' => 'pos-upgrade-key-1',
                'offline_bill_no' => 'OFF-101',
                'pos_session_id' => $session->id,
                'bill_date' => '2026-04-15',
                'price_list_id' => $pl->id,
                'items' => [[
                    'item_id' => $item->id,
                    'quantity' => '2',
                    'discount_bps' => 1000,
                    'tax_inclusive' => true,
                ]],
                'payments' => [
                    ['method' => 'CASH', 'amount_minor' => 100000],
                    ['method' => 'CARD', 'amount_minor' => 80000],
                ],
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bill = PosInvoice::query()->where('company_id', $companyId)->latest('id')->firstOrFail();
        $this->assertSame('COMPLETED', $bill->status);
        $this->assertSame($pl->id, $bill->price_list_id);
        $this->assertSame(20000, $bill->discount_minor);
        $this->assertSame(180000, $bill->grand_total_minor);

        $session->refresh();
        $this->assertSame(100000, $session->cash_sales_minor);
        $this->assertSame(80000, $session->card_sales_minor);
        $this->assertSame(300000, $session->expected_cash_minor);

        $stockAfterSale = (string) StockCostLot::query()
            ->where('company_id', $companyId)
            ->where('item_id', $item->id)
            ->sum('remaining_qty');
        $this->assertSame(0, bccomp('8.000000', $stockAfterSale, 6));

        // Cash drawer IN (+500) & OUT (-200), and guard on excessive drop
        $this->post("/pos/sessions/{$session->id}/drawer", ['direction' => 'IN', 'amount' => '500', 'reason' => 'Small change float'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->post("/pos/sessions/{$session->id}/drawer", ['direction' => 'OUT', 'amount' => '200', 'reason' => 'Safe drop'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->post("/pos/sessions/{$session->id}/drawer", ['direction' => 'OUT', 'amount' => '99999'])
            ->assertSessionHasErrors('pos');

        $session->refresh();
        $this->assertSame(50000, $session->cash_in_minor);
        $this->assertSame(20000, $session->cash_out_minor);
        $this->assertSame(330000, $session->expected_cash_minor);

        // Return POS bill -> reverses GL voucher, restores stock to 10, adjusts session cash back by 1000.00
        $this->post("/pos/bills/{$bill->id}/return", [
            'return_date' => '2026-04-16',
            'reason' => 'Size exchange return',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bill->refresh();
        $session->refresh();
        $this->assertSame('RETURNED', $bill->status);
        $this->assertNotNull($bill->return_voucher_id);
        $this->assertSame('REVERSED', Voucher::query()->findOrFail($bill->voucher_id)->status);
        $this->assertSame(0, $session->cash_sales_minor);
        $this->assertSame(0, $session->card_sales_minor);
        $this->assertSame(230000, $session->expected_cash_minor);

        $stockAfterReturn = (string) StockCostLot::query()
            ->where('company_id', $companyId)
            ->where('item_id', $item->id)
            ->sum('remaining_qty');
        $this->assertSame(0, bccomp('10.000000', $stockAfterReturn, 6));

        // Returned POS invoice is excluded from GSTR-3B outward taxable sales
        $gstr3b = app(GstReturnService::class)->generateGstr3b($companyId, $branchId, '2026-04-01', '2026-04-30', '042026');
        $this->assertSame(0, $gstr3b['sup_details']['3_1_a_outward_taxable']['txval_minor']);

        // Double return blocked
        $this->post("/pos/bills/{$bill->id}/return", ['return_date' => '2026-04-16'])
            ->assertSessionHasErrors('pos');
    }

    public function test_category_wise_store_settings_pos_po_receive_and_shift_privacy(): void
    {
        $boot = $this->org->createCompany(code: 'POSCAT', name: 'MedPlus Store Ltd', stateCode: '27', hoGstin: '27AABCP7777E1Z5', actor: 'seed');
        $companyId = $boot['company']->id;
        $branchId = $boot['branch']->id;
        $fyId = $boot['financial_year']->id;

        $admin = User::factory()->create(['email' => 'admin@poscat.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $admin->id, $admin->email, 'ADMIN', $branchId, actor: 'seed');
        $this->actingAs($admin);

        $inv = app(InventoryService::class);
        $unit = $inv->createUnit($companyId, 'BOX', 'Box', 0);
        $godown = $inv->createGodown($companyId, $branchId, 'MAIN', 'Main Counter Store', true);

        // 1. Admin configures Business Category & Salesperson POS privacy controls
        $this->post('/organization/store-settings', [
            'business_category' => 'PHARMACY',
            'pos_mode' => 'SALE_AND_RECEIVE',
            'show_shift_totals_on_pos' => false,
            'allow_pos_returns' => false,
            'allow_item_discount' => true,
            'allow_global_discount' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $company = $boot['company']->fresh();
        $this->assertSame('PHARMACY', $company->business_category);
        $this->assertFalse($company->resolvedPosSettings()['show_shift_totals_on_pos']);

        // Create category-tagged medicine items (batch + expiry tracked for inward, and regular for fast sale)
        $this->post('/items', [
            'company_id' => $companyId,
            'sku' => 'MED-SYR-01',
            'name' => 'Cough Syrup 100ml',
            'category' => 'Syrups',
            'base_unit_id' => $unit->id,
            'valuation_method' => 'FIFO',
            'selling_price' => '120',
            'gst_rate_pct' => '12',
            'reorder_level_qty' => '5',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $syrup = Item::query()->where('company_id', $companyId)->where('sku', 'MED-SYR-01')->firstOrFail();
        $this->assertSame('Syrups', $syrup->category);
        $inv->recordInward($companyId, $branchId, $godown->id, $syrup->id, '5', 8000, '2026-04-10', 'OPENING');

        $tab = $inv->createItem(
            companyId: $companyId,
            sku: 'MED-TAB-500',
            name: 'Paracetamol 500mg Strip',
            baseUnitId: $unit->id,
            gstRateBps: 1200,
            trackBatches: true,
            trackExpiry: true,
            standardCostMinor: 4000,
            sellingPriceMinor: 6000,
            category: 'Tablets & Capsules',
        );

        // Vendor & open Purchase Order (10 BOX)
        $vendor = app(PartyService::class)->createParty(
            companyId: $companyId,
            partyType: 'VENDOR',
            code: 'VND-PH',
            name: 'MedLife Distributors',
            gstin: '27AAACP1234F1Z2',
            gstRegistrationType: 'REGULAR',
        );
        $po = app(CommercialPipelineService::class)->createDocument(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $fyId,
            docType: 'PURCHASE_ORDER',
            partyId: $vendor->id,
            docDate: '2026-04-14',
            lines: [[
                'item_id' => $tab->id,
                'item_code' => $tab->sku,
                'description' => $tab->name,
                'quantity' => '10',
                'unit_price_minor' => 4000,
                'gst_rate_bps' => 1200,
            ]],
        );

        // Open POS shift with Rs 5000 float
        $this->post('/pos/sessions/open', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'godown_id' => $godown->id,
            'counter_code' => 'CTR-PH1',
            'opening_cash' => '5000',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $session = PosSession::query()->where('company_id', $companyId)->latest('id')->firstOrFail();

        // Sell with Pharmacy Doctor/Rx reference
        $this->post('/pos/sync-offline', [
            'company_id' => $companyId,
            'bills' => [[
                'idempotency_key' => 'ph-rx-sale-1',
                'offline_bill_no' => 'OFF-PH-01',
                'pos_session_id' => $session->id,
                'bill_date' => '2026-04-15',
                'service_mode' => 'COUNTER',
                'order_reference' => 'Dr. Sharma Rx-101',
                'items' => [['item_id' => $syrup->id, 'quantity' => '1', 'tax_inclusive' => true]],
                'payments' => [['method' => 'CASH', 'amount_minor' => 12000]],
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bill = PosInvoice::query()->where('company_id', $companyId)->where('idempotency_key', 'ph-rx-sale-1')->firstOrFail();
        $this->assertSame('Dr. Sharma Rx-101', $bill->order_reference);

        // 2. /pos response MUST redact drawer cash totals & expected cash from salesperson payload
        $this->get('/pos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pos/OfflinePos')
                ->where('businessCategory', 'PHARMACY')
                ->where('posSession.counter_code', 'CTR-PH1')
                ->missing('posSession.opening_cash_minor')
                ->missing('posSession.cash_sales_minor')
                ->missing('posSession.expected_cash_minor')
                ->where('lastClosedSession', null)
                ->has('pendingPurchaseOrders', 1)
            );

        // 3. Partial PO receive (6 of 10) directly from POS counter with batch & expiry
        $poLineId = $po->lines->firstOrFail()->id;
        $this->post('/pos/receive-purchase-order', [
            'pos_session_id' => $session->id,
            'purchase_order_id' => $po->id,
            'godown_id' => $godown->id,
            'challan_no' => 'CH-PH-09',
            'receive_date' => '2026-04-15',
            'lines' => [[
                'source_line_id' => $poLineId,
                'item_id' => $tab->id,
                'quantity' => 6,
                'batch_no' => 'PH-B101',
                'expiry_date' => '2028-06-30',
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('PARTIALLY_CONVERTED', $po->fresh()->status);
        $this->assertSame(1, CommercialDocument::query()->where('company_id', $companyId)->where('doc_type', 'GRN')->count());
        $this->assertSame(1, ItemBatch::query()->where('company_id', $companyId)->where('batch_no', 'PH-B101')->count());
        $tabStock = (string) StockCostLot::query()->where('company_id', $companyId)->where('item_id', $tab->id)->sum('remaining_qty');
        $this->assertSame(0, bccomp('6.000000', $tabStock, 6));

        // 4. Final PO receive (remaining 4 of 10) closes PO cleanly & removes from POS pending queue
        $this->post('/pos/receive-purchase-order', [
            'pos_session_id' => $session->id,
            'purchase_order_id' => $po->id,
            'godown_id' => $godown->id,
            'receive_date' => '2026-04-16',
            'lines' => [[
                'source_line_id' => $poLineId,
                'item_id' => $tab->id,
                'quantity' => 4,
                'batch_no' => 'PH-B102',
                'expiry_date' => '2028-12-31',
            ]],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('CONVERTED', $po->fresh()->status);
        $tabStockFull = (string) StockCostLot::query()->where('company_id', $companyId)->where('item_id', $tab->id)->sum('remaining_qty');
        $this->assertSame(0, bccomp('10.000000', $tabStockFull, 6));

        $this->get('/pos')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('pendingPurchaseOrders', 0));

        // 5. Blind Close Shift flash hides Variance when show_shift_totals_on_pos is false
        $closeResp = $this->post("/pos/sessions/{$session->id}/close", ['counted_cash' => '5120']);
        $closeResp->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Variance', (string) session('flash'));

        // 6. RBAC guard: POS_CASHIER cannot mutate Admin Main Store Settings
        $cashier = User::factory()->create(['email' => 'cashier.guard@ledgercraft.local']);
        $this->org->attachUserToCompany($companyId, $cashier->id, $cashier->email, 'POS_CASHIER', $branchId);
        $this->actingAs($cashier)
            ->withSession(['active_company_id' => $companyId, 'active_branch_id' => $branchId, 'active_fy_id' => $fyId])
            ->post('/organization/store-settings', ['business_category' => 'RESTAURANT_CAFE'])
            ->assertForbidden();
    }
}
