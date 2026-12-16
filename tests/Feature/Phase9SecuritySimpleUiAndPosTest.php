<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Organization\Services\TenantDatabaseManager;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase9SecuritySimpleUiAndPosTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private FinancialReportService $reports;

    private AuditLogService $audit;

    private int $companyAId;

    private int $branchAId;

    private int $fyAId;

    private array $accountsA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->reports = app(FinancialReportService::class);
        $this->audit = app(AuditLogService::class);

        $boot = $this->org->createCompany(
            code: 'SHOPA',
            name: 'Sharma Kirana & Electronics',
            stateCode: '27',
            hoGstin: '27AABCS1234K1Z5',
            actor: 'founder',
        );
        $this->companyAId = $boot['company']->id;
        $this->branchAId = $boot['branch']->id;
        $this->fyAId = $boot['financial_year']->id;
        $this->accountsA = $boot['accounts'];
    }

    public function test_unauthenticated_and_cross_tenant_idor_and_rbac_are_enforced(): void
    {
        // 1. Unauthenticated requests must receive 401 on API and 302 redirect on Web
        $this->getJson('/api/v1/companies')->assertStatus(401);
        $this->getJson("/api/v1/companies/{$this->companyAId}/accounts")->assertStatus(401);
        $this->postJson("/api/v1/companies/{$this->companyAId}/vouchers", [])->assertStatus(401);
        $this->get('/simple')->assertRedirect('/login');
        $this->get('/pro/overview')->assertRedirect('/login');

        // 2. Sanctum token login endpoint issues valid Bearer token
        $user = User::factory()->create([
            'email' => 'owner@sharma.local',
            'password' => Hash::make('SecretPass#2026'),
            'ui_mode' => 'SIMPLE',
            'locale' => 'hinglish',
        ]);
        $this->org->attachUserToCompany($this->companyAId, $user->id, $user->email, 'ADMIN', $this->branchAId, actor: 'seed');

        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@sharma.local',
            'password' => 'SecretPass#2026',
        ])->assertOk();
        $token = $loginRes->json('token');
        $this->assertNotEmpty($token);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'owner@sharma.local');

        // 3. Cross-tenant isolation: Company B user cannot touch Company A routes or pass Company B branch
        $bootB = $this->org->createCompany(code: 'SHOPB', name: 'Other Company Pvt Ltd', stateCode: '29', actor: 'other');
        $companyBId = $bootB['company']->id;
        $branchBId = $bootB['branch']->id;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/companies/{$companyBId}/accounts")
            ->assertStatus(403);

        // Passing Company B's branch_id to Company A endpoint must also be rejected (403)
        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/companies/{$this->companyAId}/tax/gstr1?branch_id={$branchBId}&from_date=2026-04-01&to_date=2026-04-30&return_period=042026")
            ->assertStatus(403);

        // 4. Granular RBAC middleware: POS_CASHIER can operate POS, cannot create backups or approve vouchers
        $cashier = $this->actingAsCompanyMember($this->companyAId, 'POS_CASHIER', 'cashier@sharma.local');
        Sanctum::actingAs($cashier, ['*']);

        $this->getJson("/api/v1/companies/{$this->companyAId}/items")->assertOk();
        $this->postJson("/api/v1/companies/{$this->companyAId}/backups")->assertStatus(403);
        $this->postJson("/api/v1/companies/{$this->companyAId}/dpdp/pseudonymize", [
            'subject_type' => 'PARTY',
            'subject_id' => 1,
            'reason' => 'Test',
        ])->assertStatus(403);
    }

    public function test_simple_mode_zero_jargon_workflows_post_balanced_accounting(): void
    {
        $this->actingAsCompanyMember($this->companyAId, 'ADMIN', 'shopkeeper@sharma.local', uiMode: 'SIMPLE', locale: 'hi');

        $this->get('/simple')->assertOk();
        $this->get('/simple/bill')->assertOk();
        $this->get('/simple/money-in')->assertOk();
        $this->get('/simple/money-out')->assertOk();
        $this->get('/simple/stock')->assertOk();

        // 1. Simple Mode: Add New Item + Opening Stock
        $this->post('/simple/stock', [
            'action_mode' => 'NEW_ITEM',
            'name' => 'Amul Butter 500g',
            'selling_price' => '250.00',
            'cost_price' => '200.00',
            'gst_rate_pct' => '12',
            'qty' => '20',
        ])->assertRedirect();

        // 2. Simple Mode: Quick Add Customer
        $this->post('/simple/parties', [
            'party_type' => 'CUSTOMER',
            'name' => 'Ramesh General Store',
            'phone' => '9876543210',
        ])->assertRedirect();

        $custId = (int) \App\Domains\Parties\Models\Party::query()
            ->where('company_id', $this->companyAId)
            ->where('name', 'Ramesh General Store')
            ->value('id');
        $itemId = (int) \App\Domains\Inventory\Models\Item::query()
            ->where('company_id', $this->companyAId)
            ->where('name', 'Amul Butter 500g')
            ->value('id');

        // 3. Simple Mode: Create Quick GST Bill (auto deducts stock & posts balanced SALES voucher)
        $this->post('/simple/bill', [
            'party_id' => $custId,
            'doc_date' => '2026-04-10',
            'lines' => [[
                'item_id' => $itemId,
                'description' => 'Amul Butter 500g',
                'quantity' => '2',
                'unit_price' => '250.00',
                'gst_rate_pct' => '12',
            ]],
        ])->assertRedirect();

        // 4. Simple Mode: Record Money In (₹560 received in Cash)
        $this->post('/simple/money-in', [
            'party_id' => $custId,
            'account_id' => $this->accountsA['1001'],
            'amount' => '560.00',
            'settlement_date' => '2026-04-11',
            'reference_no' => 'CASH-01',
        ])->assertRedirect();

        // 5. Simple Mode: Record Shop Expense (₹150 Rent paid via Cash)
        $this->post('/simple/money-out', [
            'out_type' => 'EXPENSE',
            'expense_account_id' => $this->accountsA['5201'],
            'cash_or_bank_account_id' => $this->accountsA['1001'],
            'amount' => '150.00',
            'payment_date' => '2026-04-12',
            'note' => 'Shop Cleaning',
        ])->assertRedirect();

        // 6. Toggle preferences cleanly (SIMPLE <-> PRO, locale hi/en/hinglish)
        $this->post('/preferences', ['ui_mode' => 'PRO', 'locale' => 'hinglish'])->assertRedirect();
        $this->get('/pro/overview')->assertOk();
        $this->get('/pro/voucher')->assertOk();
        $this->get('/pro/trial')->assertOk();
        $this->get('/pro/pnl')->assertOk();
        $this->get('/pro/bs')->assertOk();
        $this->get('/pro/enterprise')->assertOk();

        // Accounting Trial Balance must stay 100% balanced after Simple Mode operations
        $tb = $this->reports->getTrialBalance($this->companyAId, $this->fyAId);
        $this->assertTrue($tb['is_balanced']);
        $this->assertSame(0, $tb['totals']['closing_difference_minor']);
    }

    public function test_dpdp_pseudonymization_and_dual_tenancy_resolver_preserve_ledger_integrity(): void
    {
        $this->actingAsCompanyMember($this->companyAId, 'ADMIN', 'privacy@sharma.local');

        $party = app(PartyService::class)->createParty(
            companyId: $this->companyAId,
            partyType: 'CUSTOMER',
            code: 'DPDP-1',
            name: 'Priya Mehta',
            gstin: '27AABCP1111A1Z5',
            pan: 'AABCP1111A',
            email: 'priya@example.test',
            phone: '9988776655',
            addresses: [['address_type' => 'BILLING', 'line1' => '42 MG Road', 'city' => 'Mumbai', 'state_code' => '27', 'postal_code' => '400001']],
            actor: 'privacy@sharma.local',
        );

        $emp = app(PayrollRunService::class)->createEmployee(
            companyId: $this->companyAId,
            branchId: $this->branchAId,
            employeeCode: 'EMP-DPDP',
            fullName: 'Vikram Rao',
            dateOfJoining: '2026-04-01',
            pan: 'ABCPV9999Z',
            uan: '100022223333',
            bankAccountNo: '123456789012',
            ifscCode: 'HDFC0000001',
            actor: 'privacy@sharma.local',
        );

        $res = $this->postJson("/api/v1/companies/{$this->companyAId}/dpdp/pseudonymize", [
            'subject_type' => 'PARTY',
            'subject_id' => $party->id,
            'reason' => 'DPDP Sec 12 Erasure Request',
        ])->assertCreated();

        $token = $res->json('data.pseudonym_token');
        $this->assertStringStartsWith('DPDP-', $token);

        $partyFresh = $party->fresh('addresses');
        $this->assertStringContainsString('Redacted Contact', $partyFresh->name);
        $this->assertNull($partyFresh->email);
        $this->assertNull($partyFresh->pan);
        $this->assertSame('27', $partyFresh->place_of_supply_state); // GST state preserved!
        $this->assertSame('[REDACTED]', $partyFresh->addresses->first()->line1);

        $this->postJson("/api/v1/companies/{$this->companyAId}/dpdp/pseudonymize", [
            'subject_type' => 'EMPLOYEE',
            'subject_id' => $emp->id,
            'reason' => 'Ex-employee erasure',
        ])->assertCreated();

        $empFresh = $emp->fresh();
        $this->assertStringContainsString('Redacted Employee', $empFresh->full_name);
        $this->assertNull($empFresh->bank_account_no);

        // Audit SHA-256 chain & Trial Balance must remain 100% intact
        $check = $this->audit->verifyChain($this->companyAId);
        $this->assertTrue($check['valid'], $check['message']);

        // Dual-Tenancy Resolver checks
        $mgr = app(TenantDatabaseManager::class);
        $sharedCompany = \App\Domains\Organization\Models\Company::query()->findOrFail($this->companyAId);
        $this->assertSame('SHARED', $mgr->resolveProfile($sharedCompany)['tenancy_mode']);

        $sharedCompany->tenancy_mode = 'ISOLATED_DB';
        $sharedCompany->database_name = 'tenant_sharma_prod';
        $iso = $mgr->resolveProfile($sharedCompany);
        $this->assertSame('ISOLATED_DB', $iso['tenancy_mode']);
        $this->assertSame('tenant_sharma_prod', $iso['database']);

        $this->expectException(AccountingValidationException::class);
        $mgr->sanitizeDatabaseName('bad; DROP TABLE users;');
    }

    public function test_offline_pos_pwa_route_and_idempotent_sync(): void
    {
        $this->actingAsCompanyMember($this->companyAId, 'POS_CASHIER', 'pos@sharma.local');

        $invSvc = app(InventoryService::class);
        $posSvc = app(PricingAndPosService::class);

        $unit = $invSvc->createUnit($this->companyAId, 'PCS', 'Pieces', 0);
        $godown = $invSvc->createGodown($this->companyAId, $this->branchAId, 'POSG', 'Counter Store', isDefault: true);
        $item = $invSvc->createItem($this->companyAId, 'OFF-01', 'Offline Soap', $unit->id, gstRateBps: 1800, sellingPriceMinor: Money::toMinor('118'));
        $invSvc->recordInward($this->companyAId, $this->branchAId, $godown->id, $item->id, '10', Money::toMinor('80'), '2026-04-01');
        $session = $posSvc->openSession($this->companyAId, $this->branchAId, $this->fyAId, $godown->id, 'CTR-OFF', 'Cashier 1', Money::toMinor('1000'));

        $this->get('/pos')->assertOk();

        $payload = [
            'bills' => [[
                'idempotency_key' => 'offline-uuid-1111',
                'offline_bill_no' => 'OFF-900001',
                'pos_session_id' => $session->id,
                'bill_date' => '2026-04-15',
                'items' => [[
                    'item_id' => $item->id,
                    'quantity' => '2',
                    'unit_price_minor' => Money::toMinor('118'),
                    'tax_inclusive' => true,
                ]],
                'payments' => [
                    ['method' => 'CASH', 'amount_minor' => Money::toMinor('136')],
                    ['method' => 'UPI', 'amount_minor' => Money::toMinor('100')],
                ],
            ]],
        ];

        // First sync creates 1 invoice & deducts 2 units (leaving 8)
        $this->postJson("/api/v1/companies/{$this->companyAId}/pos/sync-offline", $payload)
            ->assertCreated()
            ->assertJsonPath('data.synced_count', 1)
            ->assertJsonPath('data.skipped_or_deduped_count', 0);

        // Replay of the exact same offline queue must deduplicate without double-deducting stock
        $this->postJson("/api/v1/companies/{$this->companyAId}/pos/sync-offline", $payload)
            ->assertCreated()
            ->assertJsonPath('data.synced_count', 0)
            ->assertJsonPath('data.skipped_or_deduped_count', 1);

        $stock = $invSvc->getStockSummary($this->companyAId);
        $this->assertSame('8.000000', $stock['items'][0]['qty_on_hand']);
    }

    public function test_every_simple_pro_pos_and_auth_option_works_end_to_end(): void
    {
        // 1. Test full registration flow creates user + company + ADMIN role + lands cleanly
        $this->post('/register', [
            'name' => 'Asha Traders Owner',
            'email' => 'asha@traders.test',
            'password' => 'StrongPass#99',
            'password_confirmation' => 'StrongPass#99',
            'business_name' => 'Asha General Traders',
            'state_code' => '27',
            'ui_mode' => 'SIMPLE',
            'locale' => 'hi',
        ])->assertRedirect('/');
        $this->get('/')->assertOk();
        $this->post('/logout')->assertRedirect('/login');

        // 2. Test Demo Login (local/testing) seeds full DemoCompanySeeder (Apex Enterprises) and opens Simple Home
        $this->post('/demo-login')->assertRedirect('/');
        $this->get('/simple')->assertOk();

        // 3. Test every single Pro Workspace section (all 17 modules) renders 200 cleanly on seeded data
        $sections = [
            'overview', 'voucher', 'daybook', 'parties', 'documents', 'aging',
            'inventory', 'tax', 'banking', 'assets', 'payroll', 'trial',
            'pnl', 'bs', 'coa', 'audit', 'enterprise',
        ];
        foreach ($sections as $section) {
            $this->get("/pro/{$section}")->assertOk();
        }

        // 4. Test POS Counter page + 1-click Open POS Session on Company A
        $this->actingAsCompanyMember($this->companyAId, 'ADMIN', 'e2e@sharma.local', uiMode: 'SIMPLE', locale: 'hinglish');
        $this->get('/pos')->assertOk();
        $this->post('/pos/sessions/open', [
            'company_id' => $this->companyAId,
            'branch_id' => $this->branchAId,
            'financial_year_id' => $this->fyAId,
            'counter_code' => 'CTR-E2E',
            'opening_cash' => '500.00',
        ])->assertRedirect();

        // 5. Test web voucher post, reverse, backup, and company switch
        $this->post('/vouchers', [
            'company_id' => $this->companyAId,
            'branch_id' => $this->branchAId,
            'financial_year_id' => $this->fyAId,
            'voucher_type' => 'JOURNAL',
            'voucher_date' => '2026-04-15',
            'narration' => 'E2E Web Voucher',
            'lines' => [
                ['account_id' => $this->accountsA['5201'], 'entry_type' => 'DR', 'amount' => '1000.00'],
                ['account_id' => $this->accountsA['1001'], 'entry_type' => 'CR', 'amount' => '1000.00'],
            ],
        ])->assertRedirect();

        $voucherId = (int) \App\Domains\Accounting\Models\Voucher::query()
            ->where('company_id', $this->companyAId)
            ->latest('id')
            ->value('id');
        $this->post("/vouchers/{$voucherId}/reverse", ['company_id' => $this->companyAId])->assertRedirect();
        $this->post('/enterprise/backups', ['company_id' => $this->companyAId])->assertRedirect();
        $this->post('/companies/switch', ['company_id' => $this->companyAId])->assertRedirect('/');
    }
}
