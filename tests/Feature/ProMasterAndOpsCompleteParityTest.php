<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Assets\Models\FixedAssetCategory;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Models\DocumentAttachment;
use App\Domains\Inventory\Models\Bom;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\JobWorkOrder;
use App\Domains\Inventory\Models\PosSession;
use App\Domains\Inventory\Models\TradeScheme;
use App\Domains\Inventory\Models\Unit;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Payroll\Models\Employee;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProMasterAndOpsCompleteParityTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = app(OrganizationService::class);
    }

    public function test_login_clears_stale_pos_intended_and_respects_https_forwarded_proto(): void
    {
        $boot = $this->org->createCompany(
            code: 'PRXY1',
            name: 'Proxy HTTPS Trading Co',
            stateCode: '27',
            hoGstin: '27AABCP9999C1Z5',
            actor: 'seed',
        );

        $user = User::factory()->create([
            'name' => 'Proxy Admin',
            'email' => 'proxy@ledgercraft.test',
            'password' => Hash::make('secret1234'),
            'ui_mode' => 'PRO',
            'locale' => 'en',
        ]);
        $this->org->attachUserToCompany($boot['company']->id, $user->id, $user->email, 'ADMIN', $boot['branch']->id, actor: 'seed');

        // Unauthenticated visit to /pos normally stores url.intended = /pos
        $this->withServerVariables(['HTTP_X_FORWARDED_PROTO' => 'https'])
            ->get('/pos')
            ->assertRedirect();

        // Login should clear stale /pos intended and redirect to HTTPS dashboard -> /pro/overview
        $res = $this->withServerVariables(['HTTP_X_FORWARDED_PROTO' => 'https'])
            ->withSession(['url.intended' => 'http://accounting.absnet.in/pos'])
            ->post('/login', [
                'email' => $user->email,
                'password' => 'secret1234',
                'remember' => true,
            ]);

        $res->assertRedirect('https://localhost:8000');
        $this->assertNull(session('url.intended'));
        $this->assertAuthenticatedAs($user);
        $this->get('/')->assertRedirect('/pro/overview');

        // User can create a new business & update password
        $this->actingAs($user)
            ->post('/companies', [
                'code' => 'PRXY2',
                'name' => 'Second Subsidiary Ltd',
                'state_code' => '29',
                'gst_scheme' => 'REGULAR',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('companies', ['code' => 'PRXY2']);

        $this->actingAs($user)
            ->post('/profile/password', [
                'current_password' => 'secret1234',
                'password' => 'newpass1234',
                'password_confirmation' => 'newpass1234',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('newpass1234', $user->fresh()->password));
    }

    public function test_complete_pro_masters_manufacturing_tax_banking_assets_governance_and_portals(): void
    {
        $boot = $this->org->createCompany(
            code: 'COMP1',
            name: 'Complete Parity ERP Ltd',
            stateCode: '27',
            hoGstin: '27AABCC1111C1Z5',
            actor: 'seed',
        );
        $companyId = $boot['company']->id;
        $branchId = $boot['branch']->id;
        $fyId = $boot['financial_year']->id;

        $user = User::factory()->create([
            'name' => 'Parity CA',
            'email' => 'ca-parity@ledgercraft.test',
            'password' => Hash::make('password123'),
            'ui_mode' => 'PRO',
            'locale' => 'en',
        ]);
        $this->org->attachUserToCompany($companyId, $user->id, $user->email, 'ADMIN', $branchId, actor: 'seed');
        $this->actingAs($user);

        // 1. New Pro Sections render cleanly
        foreach (['budgets', 'recurring', 'manufacturing', 'pnl', 'tax', 'coa'] as $sec) {
            $this->get("/pro/{$sec}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('Pro/Workspace')->where('activeSection', $sec));
        }

        // 2. Organization, COA Groups, Opening Balance, Cost Centres, Budgets, Recurring Templates
        $this->post('/organization/branches', ['code' => 'BR2', 'name' => 'Pune Depot', 'state_code' => '27'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/organization/financial-years', ['code' => '2027-28', 'start_date' => '2027-04-01', 'end_date' => '2028-03-31'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/organization/period-lock', ['financial_year_id' => $fyId, 'lock_date' => '2026-04-30', 'is_closed' => false])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/organization/period-lock', ['financial_year_id' => $fyId, 'lock_date' => null, 'is_closed' => false])->assertRedirect()->assertSessionHasNoErrors();

        $expGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_EXP')->firstOrFail();
        $this->post('/accounts/groups', [
            'parent_group_id' => $expGroup->id,
            'code' => 'MKT_EXP',
            'name' => 'Marketing Overheads',
            'affects_gross_profit' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $cashAcc = Account::query()->where('company_id', $companyId)->where('account_subtype', 'CASH')->firstOrFail();
        $revAcc = Account::query()->where('company_id', $companyId)->whereHas('group', fn ($q) => $q->where('root_type', 'INCOME'))->firstOrFail();
        $expAcc = Account::query()->where('company_id', $companyId)->whereHas('group', fn ($q) => $q->where('root_type', 'EXPENSE'))->firstOrFail();

        $this->post("/accounts/{$cashAcc->id}/opening-balance", ['amount' => '25000', 'balance_type' => 'DR'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/accounts/cost-centres', ['code' => 'CC-OPS', 'name' => 'Operations', 'category' => 'DEPT'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/budgets', [
            'code' => 'BUD-26',
            'name' => 'Annual Expense Budget',
            'period_type' => 'ANNUAL',
            'account_id' => $expAcc->id,
            'amount' => '150000',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->get('/pro/reports/group/INDIRECT_EXP')->assertOk()->assertJsonStructure(['data']);

        $this->post('/recurring-templates', [
            'template_type' => 'JOURNAL',
            'code' => 'REC-JV1',
            'name' => 'Monthly Rent Auto JV',
            'frequency' => 'MONTHLY',
            'start_date' => '2026-04-01',
            'dr_account_id' => $expAcc->id,
            'cr_account_id' => $cashAcc->id,
            'amount' => '10000',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/recurring-templates/process', ['run_date' => '2026-04-02'])->assertRedirect()->assertSessionHasNoErrors();

        // 3. Party Portal Token, Public Portal & Quote Response, Overdue Interest
        $partySvc = app(PartyService::class);
        $customer = $partySvc->createParty($companyId, 'CUSTOMER', 'CUST-P1', 'Portal Buyer LLP', placeOfSupplyState: '27', creditLimitMinor: Money::toMinor('500000'));
        $vendor = $partySvc->createParty($companyId, 'VENDOR', 'VEND-P1', 'Supplier Corp', placeOfSupplyState: '27');
        $portalIssued = $partySvc->issuePortalToken($companyId, $customer->id, 'Portal Test', true, actor: 'ca-parity@ledgercraft.test');
        $portalToken = $portalIssued['token'];

        $pipeline = app(CommercialPipelineService::class);
        $quote = $pipeline->createDocument($companyId, $branchId, $fyId, $customer->id, 'QUOTE', '2026-04-05', [
            ['description' => 'Annual Retainer', 'quantity' => '1', 'unit_price_minor' => Money::toMinor('10000'), 'gst_rate_bps' => 1800],
        ], postImmediately: false);

        auth()->logout();
        $this->get("/portal/{$portalToken}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portal/PartyPortal')->where('error', null));
        $this->post("/portal/{$portalToken}/quotes/{$quote->id}/respond", ['decision' => 'ACCEPTED'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('ACCEPTED', $quote->fresh()->portal_status);

        $this->actingAs($user);
        $this->post("/parties/{$customer->id}/interest", ['as_of_date' => '2026-04-30', 'post_to_ledger' => false])->assertRedirect()->assertSessionHasNoErrors();

        // 4. Inventory Masters, Inward, Physical Verification, Price List, Manufacturing BOM, Job Work, POS Close
        $this->post('/inventory/units', ['code' => 'BOX', 'name' => 'Boxes', 'decimal_places' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/inventory/units', ['code' => 'PCS', 'name' => 'Pieces', 'decimal_places' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $boxUnit = Unit::query()->where('company_id', $companyId)->where('code', 'BOX')->firstOrFail();
        $pcsUnit = Unit::query()->where('company_id', $companyId)->where('code', 'PCS')->firstOrFail();

        $this->post('/inventory/unit-conversions', ['from_unit_id' => $boxUnit->id, 'to_unit_id' => $pcsUnit->id, 'factor' => '12'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/inventory/godowns', ['code' => 'GDN-M', 'name' => 'Main Factory', 'is_default' => true])->assertRedirect()->assertSessionHasNoErrors();
        $godown = Godown::query()->where('company_id', $companyId)->where('code', 'GDN-M')->firstOrFail();

        $this->post('/items', ['company_id' => $companyId, 'sku' => 'RM-STEEL', 'name' => 'Steel Bar', 'base_unit_id' => $pcsUnit->id, 'selling_price' => '100', 'gst_rate_pct' => '18', 'valuation_method' => 'FIFO'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/items', ['company_id' => $companyId, 'sku' => 'FG-BRKT', 'name' => 'Steel Bracket', 'base_unit_id' => $pcsUnit->id, 'selling_price' => '450', 'gst_rate_pct' => '18', 'valuation_method' => 'FIFO'])->assertRedirect()->assertSessionHasNoErrors();
        $rmItem = Item::query()->where('company_id', $companyId)->where('sku', 'RM-STEEL')->firstOrFail();
        $fgItem = Item::query()->where('company_id', $companyId)->where('sku', 'FG-BRKT')->firstOrFail();

        $this->post('/stock/inward', [
            'godown_id' => $godown->id,
            'item_id' => $rmItem->id,
            'qty' => '100',
            'unit_cost' => '80',
            'movement_date' => '2026-04-01',
            'movement_type' => 'OPENING',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/stock/physical-verification', [
            'godown_id' => $godown->id,
            'count_date' => '2026-04-10',
            'item_id' => $rmItem->id,
            'counted_qty' => '98',
            'post_stock_journal' => true,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/inventory/price-lists', [
            'code' => 'PL-DLR',
            'name' => 'Dealer Tier',
            'tier' => 'DEALER',
            'item_id' => $fgItem->id,
            'unit_price' => '400',
            'min_qty' => '5',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/manufacturing/boms', [
            'finished_item_id' => $fgItem->id,
            'component_item_id' => $rmItem->id,
            'code' => 'BOM-BRK',
            'name' => 'Bracket Assy',
            'output_qty' => '1',
            'component_qty' => '2',
            'overhead_cost' => '20',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $bom = Bom::query()->where('company_id', $companyId)->firstOrFail();

        $this->post("/manufacturing/boms/{$bom->id}/produce", [
            'raw_godown_id' => $godown->id,
            'finished_godown_id' => $godown->id,
            'batches_multiplier' => '5',
            'production_date' => '2026-04-12',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/manufacturing/job-work/issue', [
            'party_id' => $vendor->id,
            'godown_id' => $godown->id,
            'finished_item_id' => $fgItem->id,
            'expected_finished_qty' => '4',
            'material_item_id' => $rmItem->id,
            'material_qty' => '8',
            'challan_no' => 'JW-CH-01',
            'challan_date' => '2026-04-13',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $jw = JobWorkOrder::query()->where('company_id', $companyId)->firstOrFail();
        $this->post("/manufacturing/job-work/{$jw->id}/receive", [
            'received_finished_qty' => '4',
            'receipt_date' => '2026-04-14',
            'labor_charge' => '200',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/pro/erp/work-centres', ['code' => 'WC-10', 'name' => 'CNC Cell', 'hourly_cost' => '500', 'daily_capacity_hours' => '8'])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/pos/sessions/open', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'godown_id' => $godown->id,
            'counter_code' => 'CTR-9',
            'opening_cash' => '1000',
        ])->assertRedirect();
        $posSess = PosSession::query()->where('company_id', $companyId)->firstOrFail();
        $this->post("/pos/sessions/{$posSess->id}/close", ['counted_cash' => '1000'])->assertRedirect()->assertSessionHasNoErrors();

        // 5. Tax, IMS, Distribution Scheme Evaluate & Claim, Banking Mappers, Line Voucher, Cheque Book/Print, UPI Link, FX Currencies
        $this->post('/tax/rate-slabs', ['hsn_sac' => '7308', 'description' => 'Steel Struct', 'gst_rate_pct' => 18, 'effective_from' => '2026-04-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/tax/tds/lower-certificates', [
            'party_id' => $vendor->id,
            'section_code' => '194C',
            'certificate_no' => 'F13-9901',
            'approved_rate_pct' => 0.5,
            'limit_amount' => '1000000',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/pro/ims/sync', [
            'supplies_json' => json_encode([['supplier_gstin' => '27AAACS1111A1Z1', 'invoice_no' => 'IMS-88', 'invoice_date' => '2026-04-12', 'taxable_minor' => 100000, 'tax_minor' => 18000]]),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/pro/distribution/schemes', ['code' => 'BXG', 'name' => '10+1', 'scheme_type' => 'BUY_X_GET_Y', 'min_qty' => '10', 'free_qty' => '1', 'item_id' => $fgItem->id])->assertRedirect();
        $scheme = TradeScheme::query()->where('company_id', $companyId)->firstOrFail();
        $this->postJson('/pro/distribution/schemes/evaluate', ['item_id' => $fgItem->id, 'order_qty' => '10', 'unit_price' => '450', 'as_of_date' => '2026-04-15'])
            ->assertOk()
            ->assertJsonStructure(['data']);
        $this->post('/pro/distribution/schemes/claim', ['scheme_id' => $scheme->id, 'claim_amount' => '450', 'claim_date' => '2026-04-16'])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/bank/accounts', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'bank_name' => 'HDFC Parity',
            'account_number' => '502000991122',
            'ifsc_code' => 'HDFC0000111',
            'account_id' => null,
            'account_type' => 'CURRENT',
            'upi_vpa' => 'parity@hdfcbank',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $bank = BankAccount::query()->where('company_id', $companyId)->firstOrFail();
        $this->post('/bank/mappers/seed')->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/bank/mappers', [
            'profile_code' => 'CUSTOM-CSV',
            'bank_name' => 'Custom Bank',
            'source_format' => 'CSV',
            'date_column' => 'Date',
            'date_format' => 'Y-m-d',
            'narration_column' => 'Narration',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $csvStmt = "Date,Description,Reference,Amount,Type,Balance\n2026-04-16,Bank Charges,CHG-01,500.00,DR,99500.00\n";
        $this->post('/bank/statements/import', [
            'company_id' => $companyId,
            'bank_account_id' => $bank->id,
            'format' => 'CSV',
            'content' => $csvStmt,
            'file_name' => 'chg.csv',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $line = BankStatementLine::query()->where('bank_account_id', $bank->id)->firstOrFail();
        $this->post("/bank/lines/{$line->id}/create-voucher", [
            'bank_account_id' => $bank->id,
            'counter_account_id' => $expAcc->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/cheque-books', ['bank_account_id' => $bank->id, 'book_name' => 'BK-1', 'start_number' => 101, 'end_number' => 150])->assertRedirect()->assertSessionHasNoErrors();
        $chq = app(ChequeAndUpiService::class)->recordCheque($companyId, $branchId, $fyId, $bank->id, 'ISSUED', Money::toMinor('2000'), '2026-04-16', '2026-04-16', 'Vendor ABC', chequeNo: '000101', counterAccountId: $expAcc->id);
        $this->get("/cheques/{$chq->id}/print")->assertOk()->assertJsonStructure(['data' => ['amount_words']]);

        $upiReq = app(ChequeAndUpiService::class)->createDynamicUpiQr($companyId, $branchId, $fyId, $bank->id, Money::toMinor('1500'), purposeNote: 'Invoice Pay');
        auth()->logout();
        $this->get("/pay/{$upiReq->payment_link_token}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portal/UpiPayLink'));
        $this->actingAs($user);
        $this->post("/upi/{$upiReq->id}/collect", ['utr_no' => 'UTR445566', 'collection_date' => '2026-04-17', 'counter_account_id' => $revAcc->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/fx/currencies/seed-indian')->assertRedirect()->assertSessionHasNoErrors();

        // 6. Fixed Assets Category / IT Dep / Impair, Payroll Structure, Enterprise Governance & Backups Decrypt
        $this->post('/fixed-assets/categories', [
            'code' => 'IT-EQ',
            'name' => 'Servers',
            'book_method' => 'WDV',
            'useful_life_months' => 36,
            'book_rate_bps' => 4000,
            'it_act_block_name' => 'Computers 40%',
            'it_act_rate_bps' => 4000,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $createdCat = FixedAssetCategory::query()->where('company_id', $companyId)->where('code', 'IT-EQ')->firstOrFail();
        $this->assertSame('WDV', $createdCat->default_book_method);
        $this->assertSame(4000, $createdCat->default_it_act_rate_bps);
        $this->post('/fixed-assets/depreciate-it')->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/payroll/seed-payheads', ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/payroll/employees', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'employee_code' => 'EMP-99',
            'full_name' => 'Suresh Raina',
            'designation' => 'Manager',
            'date_of_joining' => '2026-04-01',
            'basic_monthly' => '30000',
            'tax_regime' => 'NEW',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $emp = Employee::query()->where('company_id', $companyId)->firstOrFail();
        $this->post("/payroll/employees/{$emp->id}/structure", [
            'effective_from' => '2026-05-01',
            'basic_monthly' => '35000',
            'hra_pct' => 40,
            'special_allowance' => '2500',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $bill = $pipeline->createDocument($companyId, $branchId, $fyId, $vendor->id, 'PURCHASE_BILL', '2026-04-17', [
            ['description' => 'Office Laptop', 'quantity' => '1', 'unit_price_minor' => Money::toMinor('60000'), 'gst_rate_bps' => 1800],
        ], postImmediately: true);
        $catId = FixedAssetCategory::query()->where('company_id', $companyId)->value('id');
        $this->post("/documents/{$bill->id}/capitalize-asset", [
            'category_id' => $catId,
            'asset_code' => 'FA-LPT-9',
            'asset_name' => 'Dell Latitude',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/enterprise/approvals', ['entity_type' => 'COMMERCIAL_DOCUMENT', 'entity_id' => $bill->id, 'amount' => '60000'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/enterprise/attachments', [
            'entity_type' => 'COMMERCIAL_DOCUMENT',
            'entity_id' => $bill->id,
            'file' => UploadedFile::fake()->create('invoice.pdf', 8, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $att = DocumentAttachment::query()->where('company_id', $companyId)->firstOrFail();
        $this->get("/enterprise/attachments/{$att->id}/verify")->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/enterprise/udfs', ['company_id' => $companyId, 'target_entity' => 'COMMERCIAL_DOCUMENT', 'field_key' => 'po_ref', 'label' => 'PO Ref', 'field_type' => 'TEXT'])->assertRedirect();
        $this->post('/enterprise/udfs/values', ['entity_type' => 'COMMERCIAL_DOCUMENT', 'entity_id' => $bill->id, 'field_key' => 'po_ref', 'field_value' => 'PO-777'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/enterprise/webhooks/dispatch', ['event_name' => 'invoice.created'])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/enterprise/backups/multi', ['company_id' => $companyId, 'format' => 'JSON_BUNDLE', 'encryption_passphrase' => 'vault-pass'])->assertRedirect();
        $bkp = DatabaseBackup::query()->where('company_id', $companyId)->latest('id')->firstOrFail();
        $this->postJson("/enterprise/backups/{$bkp->id}/decrypt", ['passphrase' => 'vault-pass'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['preview', 'size_bytes']]);
    }
}
