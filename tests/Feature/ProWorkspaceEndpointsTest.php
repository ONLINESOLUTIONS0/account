<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Accounting\Models\LedgerEntry;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Assets\Models\FixedAsset;
use App\Domains\Assets\Models\FixedAssetCategory;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\BankStatementLine;
use App\Domains\Banking\Models\ChequeInstrument;
use App\Domains\Consolidation\Models\CompanyGroup;
use App\Domains\Governance\Models\ApprovalRule;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Models\PrintTemplate;
use App\Domains\Governance\Models\RbacUserRole;
use App\Domains\Governance\Models\WebhookEndpoint;
use App\Domains\Integrations\Models\AaConsent;
use App\Domains\Integrations\Models\OutboundMessage;
use App\Domains\Inventory\Models\SalesRoute;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Models\WarehouseBin;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\PartyPortalToken;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Payroll\Models\Employee;
use App\Domains\Taxation\Models\EwayBill;
use App\Domains\Taxation\Models\Gstr2bEntry;
use App\Domains\Taxation\Models\TdsEntry;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProWorkspaceEndpointsTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = app(OrganizationService::class);
    }

    public function test_branch_fy_switchers_and_dynamic_pro_workspace_filters(): void
    {
        $boot1 = $this->org->createCompany(
            code: 'PRO1',
            name: 'Pro Alpha Ltd',
            stateCode: '27',
            hoGstin: '27AABCP1234C1Z5',
            actor: 'seed',
        );
        $company1Id = $boot1['company']->id;
        $branch1Id = $boot1['branch']->id;
        $fy1Id = $boot1['financial_year']->id;

        $branch2 = Branch::query()->create([
            'company_id' => $company1Id,
            'code' => 'DL02',
            'name' => 'Delhi Branch',
            'gstin' => '07AABCP1234C1Z5',
            'state_code' => '07',
            'is_head_office' => false,
            'is_active' => true,
        ]);

        $fy2 = FinancialYear::query()->create([
            'company_id' => $company1Id,
            'code' => '2027-28',
            'start_date' => '2027-04-01',
            'end_date' => '2028-03-31',
            'is_closed' => false,
            'is_active' => false,
        ]);

        $boot2 = $this->org->createCompany(
            code: 'PRO2',
            name: 'Pro Beta Ltd',
            stateCode: '29',
            hoGstin: '29AABCP5678C1Z2',
            actor: 'seed',
        );
        $company2Id = $boot2['company']->id;

        $user = User::factory()->create([
            'email' => 'cfo@proalpha.local',
            'password' => Hash::make('Secret#2026'),
            'ui_mode' => 'PRO',
            'locale' => 'en',
        ]);
        $this->org->attachUserToCompany($company1Id, $user->id, $user->email, 'ADMIN', $branch1Id, actor: 'seed');
        $this->org->attachUserToCompany($company2Id, $user->id, $user->email, 'ADMIN', $boot2['branch']->id, actor: 'seed');

        $this->actingAs($user);

        // Switch branch and FY via new session switcher endpoints
        $this->post('/branches/switch', ['branch_id' => $branch2->id])->assertRedirect();
        $this->assertSame($branch2->id, session('active_branch_id'));

        $this->post('/financial-years/switch', ['financial_year_id' => $fy2->id])->assertRedirect();
        $this->assertSame($fy2->id, session('active_fy_id'));

        $this->get('/pro/overview')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pro/Workspace')
                ->where('activeBranch.id', $branch2->id)
                ->where('activeFy.id', $fy2->id)
                ->has('branches', 2)
                ->has('tenant.financialYears', 2)
            );

        // Switch back to primary FY and register 2 bank accounts + 2 consolidation groups
        $this->post('/financial-years/switch', ['financial_year_id' => $fy1Id])->assertRedirect();
        $bankLedgerId = (int) Account::query()->where('company_id', $company1Id)->where('account_subtype', 'BANK')->value('id');

        $this->post('/bank/accounts', [
            'company_id' => $company1Id,
            'branch_id' => $branch2->id,
            'bank_name' => 'HDFC Operating',
            'account_number' => '502000111222',
            'ifsc_code' => 'HDFC0000100',
            'account_id' => $bankLedgerId,
            'account_type' => 'CURRENT',
            'upi_vpa' => 'proalpha@hdfcbank',
        ])->assertRedirect();

        $this->post('/bank/accounts', [
            'company_id' => $company1Id,
            'branch_id' => $branch2->id,
            'bank_name' => 'ICICI Reserve',
            'account_number' => '000405009988',
            'ifsc_code' => 'ICIC0000004',
            'account_id' => null,
            'account_type' => 'CURRENT',
        ])->assertRedirect();

        $banks = BankAccount::query()->where('company_id', $company1Id)->orderBy('id')->get();
        $this->assertCount(2, $banks);

        $this->get("/pro/banking?bank_account_id={$banks[1]->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pro/Workspace')
                ->where('selectedBankAccountId', $banks[1]->id)
                ->has('bankAccounts', 2)
            );

        // Dynamic GST return period and TDS quarter query filters
        $this->get('/pro/tax?return_period=072026&quarter=Q2&from_date=2026-07-01&to_date=2026-09-30')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pro/Workspace')
                ->where('taxFilters.return_period', '072026')
                ->where('taxFilters.quarter', 'Q2')
                ->where('form26q.quarter', 'Q2')
            );

        // Create 2 consolidation groups and verify switcher query param
        $this->post('/pro/consolidation/groups', ['code' => 'GRP1', 'name' => 'Group One'])->assertRedirect();
        $this->post('/pro/consolidation/groups', ['code' => 'GRP2', 'name' => 'Group Two'])->assertRedirect();
        $groups = CompanyGroup::query()->orderBy('id')->get();
        $this->assertCount(2, $groups);

        $this->get("/pro/consolidation?group_id={$groups[1]->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Pro/Workspace')
                ->where('selectedGroupId', $groups[1]->id)
                ->has('allCompanies', 2)
            );

        // Verify all major Pro sections load cleanly
        foreach ([
            'voucher', 'daybook', 'parties', 'documents', 'aging',
            'inventory', 'distribution', 'intelligence', 'assets',
            'payroll', 'trial', 'pnl', 'bs', 'coa', 'audit', 'enterprise',
        ] as $section) {
            $this->get("/pro/{$section}")->assertOk();
        }

        // Switching company clears branch/FY session keys
        $this->post('/companies/switch', ['company_id' => $company2Id])->assertRedirect();
        $this->assertSame($company2Id, session('active_company_id'));
        $this->assertNull(session('active_branch_id'));
        $this->assertNull(session('active_fy_id'));
    }

    public function test_newly_wired_pro_actions_routes_and_rbac_guards(): void
    {
        $boot1 = $this->org->createCompany(
            code: 'ACT1',
            name: 'Action Corp Ltd',
            stateCode: '27',
            hoGstin: '27AABCA1234D1Z5',
            actor: 'seed',
        );
        $companyId = $boot1['company']->id;
        $branchId = $boot1['branch']->id;
        $fyId = $boot1['financial_year']->id;
        $accs = $boot1['accounts'];

        $branch2 = Branch::query()->create([
            'company_id' => $companyId,
            'code' => 'PN02',
            'name' => 'Pune Depot',
            'gstin' => '27AABCA1234D1Z5',
            'state_code' => '27',
            'is_head_office' => false,
            'is_active' => true,
        ]);

        $boot2 = $this->org->createCompany(
            code: 'ACT2',
            name: 'Action Subsidiary Ltd',
            stateCode: '27',
            hoGstin: '27AABCA9999D1Z1',
            actor: 'seed',
        );
        $subCompanyId = $boot2['company']->id;

        // 1. Unauthenticated access must redirect to login
        $this->get("/pro/reports/ledger/{$accs['1001']}")->assertRedirect('/login');

        // 2. VIEWER role must be blocked with 403 on write endpoints
        $viewer = User::factory()->create(['email' => 'viewer@action.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $viewer->id, $viewer->email, 'VIEWER', $branchId, actor: 'seed');
        $this->actingAs($viewer);

        $this->post('/bank/accounts', ['company_id' => $companyId, 'bank_name' => 'X', 'account_number' => '1', 'account_type' => 'CURRENT'])->assertStatus(403);
        $this->post('/enterprise/roles/seed', ['company_id' => $companyId])->assertStatus(403);
        $this->post('/fixed-assets/seed-categories', ['company_id' => $companyId])->assertStatus(403);

        // 3. Full ADMIN Pro Mode action suite
        $admin = User::factory()->create(['email' => 'admin@action.local', 'ui_mode' => 'PRO']);
        $this->org->attachUserToCompany($companyId, $admin->id, $admin->email, 'ADMIN', $branchId, actor: 'seed');
        $this->org->attachUserToCompany($subCompanyId, $admin->id, $admin->email, 'ADMIN', $boot2['branch']->id, actor: 'seed');
        $this->actingAs($admin);

        // Multi-line voucher with cost centre
        $cc = CostCentre::query()->create(['company_id' => $companyId, 'code' => 'SALES-CC', 'name' => 'Field Sales', 'is_active' => true]);
        $cashId = $accs['1001'];
        $bankLedgerId = (int) Account::query()->where('company_id', $companyId)->where('account_subtype', 'BANK')->value('id');
        $salesId = (int) Account::query()->where('company_id', $companyId)->where('code', '4001')->value('id');
        $expId = $accs['5201'];

        $this->post('/vouchers', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'voucher_type' => 'PAYMENT',
            'voucher_date' => '2026-04-10',
            'reference_no' => 'V-REF-1',
            'narration' => 'Rent & Utilities split',
            'lines' => [
                ['account_id' => $expId, 'entry_type' => 'DR', 'amount' => '1500.00', 'cost_centre_id' => $cc->id],
                ['account_id' => $cashId, 'entry_type' => 'CR', 'amount' => '1500.00', 'cost_centre_id' => null],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, Voucher::query()->where('company_id', $companyId)->count());

        // Ledger statement drill-down JSON
        $this->getJson("/pro/reports/ledger/{$cashId}?financial_year_id={$fyId}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['entries']]);

        // Party portal token
        $partySvc = app(PartyService::class);
        $customer = $partySvc->createParty($companyId, 'CUSTOMER', 'CUST1', 'Bharat Retail', gstin: '27AABCB1111A1Z5', pan: 'AABCB1111A', placeOfSupplyState: '27');
        $vendor = $partySvc->createParty($companyId, 'VENDOR', 'VEND1', 'Prime Supplies LLP', gstin: '27AABCP2222B1Z5', pan: 'AABCP2222B', placeOfSupplyState: '27');

        $this->post("/parties/{$customer->id}/portal-token", ['company_id' => $companyId])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame(1, PartyPortalToken::query()->where('party_id', $customer->id)->count());

        // Multi-line document draft -> post -> print JSON -> e-way bill
        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $customer->id,
            'doc_type' => 'TAX_INVOICE',
            'doc_date' => '2026-04-12',
            'post_immediately' => false,
            'lines' => [
                ['description' => 'Audit Software License', 'quantity' => '1', 'unit_price' => '10000', 'gst_rate_pct' => '18', 'hsn_sac' => '998314'],
                ['description' => 'Onboarding Fee', 'quantity' => '2', 'unit_price' => '2500', 'gst_rate_pct' => '18', 'hsn_sac' => '998314'],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $invoice = CommercialDocument::query()->where('company_id', $companyId)->latest('id')->firstOrFail();
        $this->assertSame('DRAFT', $invoice->status);

        $this->post("/documents/{$invoice->id}/post", ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('POSTED', $invoice->fresh()->status);

        $this->getJson("/documents/{$invoice->id}/print")
            ->assertOk()
            ->assertJsonStructure(['data' => ['html', 'doc_no']]);

        $this->post("/documents/{$invoice->id}/ewaybill", [
            'company_id' => $companyId,
            'vehicle_no' => 'MH12AB4321',
            'distance_km' => 150,
            'transport_mode' => 'ROAD',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, EwayBill::query()->where('document_id', $invoice->id)->count());

        // Tax JSON export, GSTR-2B import/reconcile, TDS deduct + ITNS 281 challan
        $this->get('/tax/export/gstr1?return_period=042026&from_date=2026-04-01&to_date=2027-03-31')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="gstr1-042026.json"');
        $this->get('/tax/export/gstr3b?return_period=042026&from_date=2026-04-01&to_date=2027-03-31')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="gstr3b-042026.json"');

        $this->post('/tax/gstr2b/import', [
            'company_id' => $companyId,
            'return_period' => '042026',
            'entries_json' => json_encode([[
                'supplier_gstin' => '27AABCP2222B1Z5',
                'invoice_no' => 'PB-101',
                'invoice_date' => '2026-04-12',
                'invoice_value_minor' => 1180000,
                'taxable_minor' => 1000000,
                'cgst_minor' => 90000,
                'sgst_minor' => 90000,
            ]]),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, Gstr2bEntry::query()->where('company_id', $companyId)->count());

        $this->post('/tax/gstr2b/reconcile', [
            'company_id' => $companyId,
            'return_period' => '042026',
            'from_date' => '2026-04-01',
            'to_date' => '2027-03-31',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/bank/accounts', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'bank_name' => 'Axis Main',
            'account_number' => '9120200123456',
            'ifsc_code' => 'UTIB0000100',
            'account_id' => $bankLedgerId,
            'account_type' => 'CURRENT',
            'upi_vpa' => 'action@axisbank',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $bankAccount = BankAccount::query()->where('company_id', $companyId)->firstOrFail();

        app(TdsTcsService::class)->seedStandardSections($companyId);
        $this->post('/tax/tds/deduct', [
            'company_id' => $companyId,
            'party_id' => $vendor->id,
            'section_code' => '194J',
            'gross_amount' => '50000',
            'deduction_date' => '2026-04-14',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $tdsIds = TdsEntry::query()->where('company_id', $companyId)->where('status', 'DEDUCTED')->pluck('id')->all();
        $this->assertNotEmpty($tdsIds);

        $this->post('/tax/tds/challan', [
            'company_id' => $companyId,
            'challan_no' => 'ITNS-281-99',
            'bsr_code' => '0510002',
            'payment_date' => '2026-04-15',
            'section_code' => '194J',
            'tds_entry_ids' => $tdsIds,
            'bank_account_id' => $bankAccount->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('DEPOSITED', TdsEntry::query()->findOrFail($tdsIds[0])->status);

        // Banking CSV statement import, manual match, unmatch, and cheque bounce
        $csv = "Date,Description,Reference,Amount,Type,Balance\n2026-04-15,ITNS 281 TDS,ITNS-281-99,5000.00,DR,95000.00\n";
        $this->post('/bank/statements/import', [
            'company_id' => $companyId,
            'bank_account_id' => $bankAccount->id,
            'format' => 'CSV',
            'content' => $csv,
            'file_name' => 'april.csv',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $stmtLine = BankStatementLine::query()->where('bank_account_id', $bankAccount->id)->firstOrFail();
        $ledgerEntry = LedgerEntry::query()
            ->where('company_id', $companyId)
            ->where('account_id', $bankAccount->account_id)
            ->where('entry_type', 'CR')
            ->where('base_amount_minor', Money::toMinor('5000.00'))
            ->firstOrFail();

        $this->post("/bank/lines/{$stmtLine->id}/match", [
            'company_id' => $companyId,
            'ledger_entry_id' => $ledgerEntry->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('MANUAL_MATCHED', $stmtLine->fresh()->recon_status);

        $this->post("/bank/lines/{$stmtLine->id}/unmatch", ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('UNMATCHED', $stmtLine->fresh()->recon_status);

        $this->post('/cheques', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'bank_account_id' => $bankAccount->id,
            'direction' => 'RECEIVED',
            'payee_or_drawer_name' => 'Bharat Retail',
            'party_id' => $customer->id,
            'amount' => '2500.00',
            'cheque_no' => 'CHQ-7712',
            'cheque_date' => '2026-04-16',
            'issue_or_receive_date' => '2026-04-16',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $cheque = ChequeInstrument::query()->where('company_id', $companyId)->firstOrFail();

        $this->post("/cheques/{$cheque->id}/bounce", [
            'company_id' => $companyId,
            'bounced_date' => '2026-04-17',
            'reason' => 'Refer to Drawer',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('BOUNCED', $cheque->fresh()->status);

        // Fixed Assets seed categories + register + inter-branch transfer
        $this->post('/fixed-assets/seed-categories', ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $cat = FixedAssetCategory::query()->where('company_id', $companyId)->firstOrFail();

        $this->post('/fixed-assets', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'category_id' => $cat->id,
            'asset_code' => 'FA-IT-01',
            'name' => 'Workstation Tower',
            'gross_cost' => '80000',
            'purchase_date' => '2026-04-05',
            'put_to_use_date' => '2026-04-05',
            'credit_account_id' => $bankLedgerId,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $asset = FixedAsset::query()->where('company_id', $companyId)->firstOrFail();

        $this->post("/fixed-assets/{$asset->id}/transfer", [
            'company_id' => $companyId,
            'movement_date' => '2026-04-20',
            'to_branch_id' => $branch2->id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($branch2->id, $asset->fresh()->branch_id);

        // Payroll seed payheads + employee + attendance + run + statutory remit
        $this->post('/payroll/seed-payheads', ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/payroll/employees', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'employee_code' => 'EMP-100',
            'full_name' => 'Aarav Kulkarni',
            'designation' => 'Accountant',
            'date_of_joining' => '2026-04-01',
            'basic_monthly' => '25000',
            'tax_regime' => 'NEW',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $emp = Employee::query()->where('company_id', $companyId)->firstOrFail();

        $this->post('/payroll/attendance', [
            'company_id' => $companyId,
            'employee_id' => $emp->id,
            'pay_period' => '2026-04',
            'calendar_days' => 30,
            'days_worked' => '29',
            'lop_days' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/payroll/runs', [
            'company_id' => $companyId,
            'financial_year_id' => $fyId,
            'pay_period' => '2026-04',
            'run_date' => '2026-04-30',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/payroll/remit', [
            'company_id' => $companyId,
            'statutory_type' => 'EPF',
            'amount' => '1800',
            'bank_ledger_account_id' => $bankLedgerId,
            'payment_date' => '2026-05-05',
            'challan_ref' => 'EPF-TRRN-1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        // Enterprise RBAC, Approval rules, Webhooks, Print Templates, Parties CSV import, Backup verify & download
        $this->post('/enterprise/roles/seed', ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/enterprise/roles/assign', [
            'company_id' => $companyId,
            'actor_identifier' => 'ca@action.local',
            'role_code' => 'ACCOUNTANT',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(RbacUserRole::query()->where('company_id', $companyId)->where('actor_identifier', 'ca@action.local')->exists());

        $this->post('/enterprise/approval-rules', [
            'company_id' => $companyId,
            'entity_type' => 'VOUCHER',
            'min_amount' => '25000',
            'required_role_code' => 'APPROVER',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, ApprovalRule::query()->where('company_id', $companyId)->count());

        $this->post('/enterprise/webhooks', [
            'company_id' => $companyId,
            'name' => 'ERP Webhook',
            'target_url' => 'https://example.test/hooks/erp',
            'events' => ['voucher.posted'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, WebhookEndpoint::query()->where('company_id', $companyId)->count());

        $this->post('/enterprise/print-templates', [
            'company_id' => $companyId,
            'template_code' => 'A4_CLEAN',
            'name' => 'Clean A4',
            'doc_type' => 'TAX_INVOICE',
            'paper_size' => 'A4',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, PrintTemplate::query()->where('company_id', $companyId)->where('template_code', 'A4_CLEAN')->count());

        $csvParties = "code,name,party_type,gstin,credit_limit,credit_days\nIMP1,Imported Buyer,CUSTOMER,27AABCI1111A1Z5,50000,30\n";
        $this->post('/enterprise/imports/parties-csv', [
            'company_id' => $companyId,
            'csv_content' => $csvParties,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/enterprise/backups', ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $backup = DatabaseBackup::query()->where('company_id', $companyId)->firstOrFail();

        $this->post("/enterprise/backups/{$backup->id}/verify", ['company_id' => $companyId])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('VERIFIED', $backup->fresh()->status);

        $this->get("/enterprise/backups/{$backup->id}/download")->assertOk();

        // NextGen: Distribution bin/lot/FEFO/visit + Intelligence 3-way-match/AA/message + Consolidation members/landed cost
        $invSvc = app(InventoryService::class);
        $unit = $invSvc->createUnit($companyId, 'PCS', 'Pieces', 0);
        $godown = $invSvc->createGodown($companyId, $branchId, 'GDN1', 'Main Godown', isDefault: true, actor: 'seed');
        $item = $invSvc->createItem($companyId, 'SKU-NG-1', 'Router Pro', $unit->id, sellingPriceMinor: Money::toMinor('2000'), actor: 'seed');
        $invSvc->recordInward(
            companyId: $companyId,
            branchId: $branchId,
            godownId: $godown->id,
            itemId: $item->id,
            qty: '20',
            unitCostMinor: Money::toMinor('1200'),
            movementDate: '2026-04-01',
        );
        $lot = StockCostLot::query()->where('company_id', $companyId)->where('item_id', $item->id)->firstOrFail();

        $this->post('/pro/distribution/bins', ['godown_id' => $godown->id, 'rack_code' => 'R1', 'bin_code' => 'B1', 'capacity_qty' => '50'])->assertRedirect();
        $bin = WarehouseBin::query()->where('company_id', $companyId)->firstOrFail();

        $this->post('/pro/distribution/assign-lot', ['lot_id' => $lot->id, 'bin_id' => $bin->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson('/pro/distribution/fefo-pick', ['godown_id' => $godown->id, 'item_id' => $item->id, 'qty' => '5'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['allocated_qty', 'picks']]);

        $this->post('/pro/distribution/routes', ['route_code' => 'RT1', 'name' => 'North Beat', 'salesman_name' => 'Karan', 'beat_day' => 'MONDAY'])->assertRedirect();
        $route = SalesRoute::query()->where('company_id', $companyId)->firstOrFail();
        $this->post('/pro/distribution/visits', [
            'sales_route_id' => $route->id,
            'party_id' => $customer->id,
            'visit_date' => '2026-04-18',
            'order_amount' => '1500',
            'collection_amount' => '500',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->post('/documents', [
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $fyId,
            'party_id' => $vendor->id,
            'doc_type' => 'PURCHASE_BILL',
            'doc_date' => '2026-04-18',
            'description' => 'Raw Routers',
            'quantity' => '1',
            'unit_price' => '5000',
            'gst_rate_pct' => '18',
            'post_immediately' => true,
        ])->assertRedirect();
        $bill = CommercialDocument::query()->where('company_id', $companyId)->where('doc_type', 'PURCHASE_BILL')->firstOrFail();
        $this->post('/pro/intelligence/three-way-match', ['company_id' => $companyId, 'document_id' => $bill->id])->assertRedirect();

        $this->post('/pro/intelligence/aa-consent', [
            'bank_account_id' => $bankAccount->id,
            'fip_id' => 'HDFC-FIP',
            'date_from' => '2026-04-01',
            'date_to' => '2026-04-30',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $consent = AaConsent::query()->where('company_id', $companyId)->firstOrFail();
        $this->post("/pro/intelligence/aa-consent/{$consent->id}/activate")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ACTIVE', $consent->fresh()->status);

        $this->post('/pro/intelligence/send-message', [
            'channel' => 'WHATSAPP',
            'recipient' => '9876543210',
            'template_code' => 'INVOICE_REMINDER',
            'message_text' => 'Payment due reminder',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, OutboundMessage::query()->where('company_id', $companyId)->count());

        $this->post('/pro/consolidation/groups', ['code' => 'CG1', 'name' => 'Action Group'])->assertRedirect();
        $grp = CompanyGroup::query()->where('code', 'CG1')->firstOrFail();
        $this->post('/pro/consolidation/members', [
            'group_id' => $grp->id,
            'company_id' => $subCompanyId,
            'role' => 'SUBSIDIARY',
            'ownership_bps' => 8000,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $grp->members()->count());

        $this->post('/pro/erp/landed-cost', [
            'cost_date' => '2026-04-18',
            'clearing_account_id' => $expId,
            'total_charge' => '2400',
            'lot_ids' => [$lot->id],
            'basis' => 'VALUE',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }
}
