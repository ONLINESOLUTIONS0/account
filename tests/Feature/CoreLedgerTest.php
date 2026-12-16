<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Exceptions\DuplicateIdempotencyException;
use App\Domains\Accounting\Exceptions\ImmutabilityViolationException;
use App\Domains\Accounting\Exceptions\PeriodLockedException;
use App\Domains\Accounting\Exceptions\UnbalancedVoucherException;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Services\OrganizationService;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoreLedgerTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private LedgerService $ledger;

    private FinancialReportService $reports;

    private AuditLogService $audit;

    private int $companyId;

    private int $branchId;

    private int $fyId;

    /** @var array<string, int> */
    private array $accounts;

    /** @var array<string, int> */
    private array $groups;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->ledger = app(LedgerService::class);
        $this->reports = app(FinancialReportService::class);
        $this->audit = app(AuditLogService::class);

        $boot = $this->org->createCompany(
            code: 'ACME',
            name: 'Acme Traders Pvt Ltd',
            hoGstin: '27AABCA1234C1Z5',
            stateCode: '27',
            actor: 'founder',
        );

        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
        $this->groups = $boot['groups'];
    }

    public function test_company_seed_and_audit_chain(): void
    {
        $this->assertCount(29, $this->groups);
        $this->assertCount(20, $this->accounts);

        $seriesCount = DB::table('voucher_series')->where('company_id', $this->companyId)->count();
        $this->assertSame(11, $seriesCount);

        $check = $this->audit->verifyChain($this->companyId);
        $this->assertTrue($check['valid'], $check['message']);
    }

    public function test_rejects_unbalanced_and_single_leg_vouchers(): void
    {
        $cashId = $this->accounts['1001'];
        $capId = $this->accounts['3001'];

        try {
            $this->ledger->createVoucher(
                $this->companyId,
                $this->branchId,
                $this->fyId,
                'RECEIPT',
                '2026-04-05',
                [
                    new VoucherLineData($cashId, 'DR', 10000),
                    new VoucherLineData($capId, 'CR', 9999),
                ],
                actor: 'accountant',
            );
            $this->fail('Expected UnbalancedVoucherException for DR != CR.');
        } catch (UnbalancedVoucherException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(UnbalancedVoucherException::class);
        $this->ledger->createVoucher(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            'JOURNAL',
            '2026-04-05',
            [new VoucherLineData($cashId, 'DR', 10000)],
            actor: 'accountant',
        );
    }

    public function test_mysql_triggers_enforce_immutability_and_balance(): void
    {
        $cashId = $this->accounts['1001'];
        $capId = $this->accounts['3001'];

        $posted = $this->ledger->createVoucher(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            'RECEIPT',
            '2026-04-02',
            [
                new VoucherLineData($cashId, 'DR', 50000),
                new VoucherLineData($capId, 'CR', 50000),
            ],
            actor: 'accountant',
        );

        // 1. Mutating posted voucher narration blocked by MySQL trigger
        try {
            DB::table('vouchers')->where('id', $posted->id)->update(['narration' => 'tampered']);
            $this->fail('MySQL trigger should block updating posted voucher.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // 2. Deleting posted voucher blocked by MySQL trigger
        try {
            DB::table('vouchers')->where('id', $posted->id)->delete();
            $this->fail('MySQL trigger should block deleting posted voucher.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('deleted', $e->getMessage());
        }

        // 3. Updating, deleting, or inserting ledger_entries on posted voucher blocked
        try {
            DB::table('ledger_entries')->where('voucher_id', $posted->id)->update(['base_amount_minor' => 1]);
            $this->fail('MySQL trigger should block updating posted ledger_entries.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            DB::table('ledger_entries')->where('voucher_id', $posted->id)->delete();
            $this->fail('MySQL trigger should block deleting posted ledger_entries.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('deleted', $e->getMessage());
        }

        try {
            DB::table('ledger_entries')->insert([
                'voucher_id' => $posted->id,
                'company_id' => $this->companyId,
                'branch_id' => $this->branchId,
                'line_no' => 99,
                'account_id' => $cashId,
                'entry_type' => 'DR',
                'amount_minor' => 100,
                'currency' => 'INR',
                'exchange_rate' => '1.000000',
                'base_amount_minor' => 100,
                'line_narration' => 'inject',
            ]);
            $this->fail('MySQL trigger should block inserting lines into posted voucher.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('finalized', $e->getMessage());
        }

        // 4. Audit logs are append-only in MySQL
        try {
            DB::table('audit_logs')->where('company_id', $this->companyId)->update(['actor' => 'evil']);
            $this->fail('MySQL trigger should block modifying audit_logs.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            DB::table('audit_logs')->where('company_id', $this->companyId)->delete();
            $this->fail('MySQL trigger should block deleting audit_logs.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        // 5. Direct SQL posting of unbalanced DRAFT voucher blocked by trg_vouchers_before_update
        $badVid = DB::table('vouchers')->insertGetId([
            'company_id' => $this->companyId,
            'branch_id' => $this->branchId,
            'financial_year_id' => $this->fyId,
            'voucher_type' => 'JOURNAL',
            'voucher_no' => 'RAW-001',
            'voucher_date' => '2026-04-03',
            'narration' => 'unbalanced raw test',
            'status' => 'DRAFT',
            'is_non_posting' => 0,
            'created_by' => 'raw',
        ]);
        DB::table('ledger_entries')->insert([
            [
                'voucher_id' => $badVid,
                'company_id' => $this->companyId,
                'branch_id' => $this->branchId,
                'line_no' => 1,
                'account_id' => $cashId,
                'entry_type' => 'DR',
                'amount_minor' => 500,
                'currency' => 'INR',
                'exchange_rate' => '1.000000',
                'base_amount_minor' => 500,
                'line_narration' => '',
            ],
            [
                'voucher_id' => $badVid,
                'company_id' => $this->companyId,
                'branch_id' => $this->branchId,
                'line_no' => 2,
                'account_id' => $capId,
                'entry_type' => 'CR',
                'amount_minor' => 400,
                'currency' => 'INR',
                'exchange_rate' => '1.000000',
                'base_amount_minor' => 400,
                'line_narration' => '',
            ],
        ]);

        try {
            DB::table('vouchers')->where('id', $badVid)->update(['status' => 'POSTED']);
            $this->fail('MySQL trigger should block posting an unbalanced voucher.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Unbalanced voucher', $e->getMessage());
        }
    }

    public function test_maker_checker_approval_and_reversal(): void
    {
        $cashId = $this->accounts['1001'];
        $rentId = $this->accounts['5201'];

        $pending = $this->ledger->createVoucher(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            'PAYMENT',
            '2026-04-10',
            [
                new VoucherLineData($rentId, 'DR', 250000),
                new VoucherLineData($cashId, 'CR', 250000),
            ],
            narration: 'April office rent',
            postImmediately: false,
            submitForApproval: true,
            actor: 'junior_clerk',
        );
        $this->assertSame('PENDING_APPROVAL', $pending->status);

        $tbBefore = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertSame(0, $tbBefore['totals']['period_dr_minor']);

        $posted = $this->ledger->approveAndPostVoucher($this->companyId, $pending->id, 'finance_manager');
        $this->assertSame('POSTED', $posted->status);

        $tbAfter = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertSame(250000, $tbAfter['totals']['period_dr_minor']);
        $this->assertTrue($tbAfter['is_balanced']);

        $rev = $this->ledger->reverseVoucher($this->companyId, $pending->id, '2026-04-11', 'Wrong month', 'finance_manager');
        $this->assertSame('REVERSED', $rev['original_voucher']->status);
        $this->assertSame('POSTED', $rev['reversal_voucher']->status);

        try {
            $this->ledger->reverseVoucher($this->companyId, $pending->id, actor: 'finance_manager');
            $this->fail('Double reversal must fail.');
        } catch (ImmutabilityViolationException) {
            $this->addToAssertionCount(1);
        }

        $stmt = $this->reports->getLedgerStatement($this->companyId, $this->fyId, $rentId);
        $this->assertSame(0, $stmt['closing_balance_minor']);

        $check = $this->audit->verifyChain($this->companyId);
        $this->assertTrue($check['valid'], $check['message']);
    }

    public function test_period_lock_idempotency_and_contra_validation(): void
    {
        $cashId = $this->accounts['1001'];
        $bankId = $this->accounts['1002'];
        $salesId = $this->accounts['4001'];

        try {
            $this->ledger->createVoucher(
                $this->companyId,
                $this->branchId,
                $this->fyId,
                'CONTRA',
                '2026-04-12',
                [
                    new VoucherLineData($bankId, 'DR', 10000),
                    new VoucherLineData($salesId, 'CR', 10000),
                ],
            );
            $this->fail('CONTRA should reject Sales account.');
        } catch (AccountingValidationException) {
            $this->addToAssertionCount(1);
        }

        $this->ledger->createVoucher(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            'CONTRA',
            '2026-04-12',
            [
                new VoucherLineData($bankId, 'DR', 10000),
                new VoucherLineData($cashId, 'CR', 10000),
            ],
            idempotencyKey: 'retry-key-1',
        );

        try {
            $this->ledger->createVoucher(
                $this->companyId,
                $this->branchId,
                $this->fyId,
                'CONTRA',
                '2026-04-12',
                [
                    new VoucherLineData($bankId, 'DR', 10000),
                    new VoucherLineData($cashId, 'CR', 10000),
                ],
                idempotencyKey: 'retry-key-1',
            );
            $this->fail('Duplicate idempotency key must fail.');
        } catch (DuplicateIdempotencyException) {
            $this->addToAssertionCount(1);
        }

        $this->org->setPeriodLock($this->companyId, $this->fyId, '2026-04-30', actor: 'admin');

        $this->expectException(PeriodLockedException::class);
        $this->ledger->createVoucher(
            $this->companyId,
            $this->branchId,
            $this->fyId,
            'CONTRA',
            '2026-04-25',
            [
                new VoucherLineData($cashId, 'DR', 5000),
                new VoucherLineData($bankId, 'CR', 5000),
            ],
        );
    }

    public function test_full_accounting_cycle_budgets_ratios_and_year_end_roll_forward(): void
    {
        $customer = $this->ledger->createAccount(
            $this->companyId,
            $this->groups['SUNDRY_DR'],
            'CUST-001',
            'Apex Retail Mart',
            accountSubtype: 'CUSTOMER',
            actor: 'admin',
        );
        $vendor = $this->ledger->createAccount(
            $this->companyId,
            $this->groups['SUNDRY_CR'],
            'VEND-001',
            'Bharat Distributors',
            accountSubtype: 'VENDOR',
            actor: 'admin',
        );
        $cc = $this->ledger->createCostCentre($this->companyId, 'MUM-OPS', 'Mumbai Ops', branchId: $this->branchId, actor: 'admin');

        $budget = $this->ledger->createBudget(
            $this->companyId,
            $this->fyId,
            'FY26-RENT',
            'Mumbai Rent Budget',
            lines: [[
                'account_id' => $this->accounts['5201'],
                'cost_centre_id' => $cc->id,
                'period_start' => '2026-04-01',
                'period_end' => '2026-04-30',
                'amount_minor' => Money::toMinor('15000'),
            ]],
        );

        $cashId = $this->accounts['1001'];
        $bankId = $this->accounts['1002'];

        // 1. Capital ₹5,00,000
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'RECEIPT', '2026-04-01', [
            new VoucherLineData($cashId, 'DR', Money::toMinor('500000')),
            new VoucherLineData($this->accounts['3001'], 'CR', Money::toMinor('500000')),
        ]);
        // 2. Bank deposit ₹4,00,000
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'CONTRA', '2026-04-02', [
            new VoucherLineData($bankId, 'DR', Money::toMinor('400000')),
            new VoucherLineData($cashId, 'CR', Money::toMinor('400000')),
        ]);
        // 3. Purchase ₹1,00,000 + 18% Input GST
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'PURCHASE', '2026-04-05', [
            new VoucherLineData($this->accounts['5001'], 'DR', Money::toMinor('100000'), costCentreId: $cc->id),
            new VoucherLineData($this->accounts['1201'], 'DR', Money::toMinor('9000')),
            new VoucherLineData($this->accounts['1202'], 'DR', Money::toMinor('9000')),
            new VoucherLineData($vendor->id, 'CR', Money::toMinor('118000')),
        ]);
        // 4. Sale ₹1,80,000 + 18% Output GST
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'SALES', '2026-04-10', [
            new VoucherLineData($customer->id, 'DR', Money::toMinor('212400')),
            new VoucherLineData($this->accounts['4001'], 'CR', Money::toMinor('180000'), costCentreId: $cc->id),
            new VoucherLineData($this->accounts['2001'], 'CR', Money::toMinor('16200')),
            new VoucherLineData($this->accounts['2002'], 'CR', Money::toMinor('16200')),
        ]);
        // 5. Rent ₹20,000 (exceeds ₹15,000 budget!)
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'PAYMENT', '2026-04-15', [
            new VoucherLineData($this->accounts['5201'], 'DR', Money::toMinor('20000'), costCentreId: $cc->id),
            new VoucherLineData($bankId, 'CR', Money::toMinor('20000')),
        ]);
        // 6. Receipt ₹1,00,000 & Payment ₹50,000
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'RECEIPT', '2026-04-20', [
            new VoucherLineData($bankId, 'DR', Money::toMinor('100000')),
            new VoucherLineData($customer->id, 'CR', Money::toMinor('100000')),
        ]);
        $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'PAYMENT', '2026-04-21', [
            new VoucherLineData($vendor->id, 'DR', Money::toMinor('50000')),
            new VoucherLineData($bankId, 'CR', Money::toMinor('50000')),
        ]);

        // Trial Balance & Financial Statements
        $tb = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertTrue($tb['is_balanced']);
        $this->assertSame(0, $tb['totals']['closing_difference_minor']);

        $pnl = $this->reports->getProfitAndLoss($this->companyId, $this->fyId, closingStockMinor: Money::toMinor('35000'));
        $this->assertSame(Money::toMinor('115000'), $pnl['trading']['gross_profit_minor']);
        $this->assertSame(Money::toMinor('95000'), $pnl['net_profit_minor']);

        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId, closingStockMinor: Money::toMinor('35000'));
        $this->assertTrue($bs['is_balanced']);
        $this->assertSame(Money::toMinor('695400'), $bs['total_assets_minor']);
        $this->assertSame(Money::toMinor('695400'), $bs['total_liabilities_and_equity_minor']);

        // Budget Variance alert
        $variance = $this->reports->getBudgetVariance($this->companyId, $budget->id);
        $this->assertTrue($variance['lines'][0]['is_over_budget']);
        $this->assertSame(Money::toMinor('-5000'), $variance['lines'][0]['variance_minor']);

        // Ratio Analysis
        $ratios = $this->reports->getRatioAnalysis($this->companyId, $this->fyId, closingStockMinor: Money::toMinor('35000'));
        $this->assertGreaterThan(5.0, $ratios['current_ratio']);

        // Year-End Closing & Roll-Forward into FY 2027-28
        $roll = $this->org->closeFinancialYearAndRollForward(
            companyId: $this->companyId,
            closingFyId: $this->fyId,
            nextFyCode: '2027-28',
            nextStartDate: '2027-04-01',
            nextEndDate: '2028-03-31',
            closingStockMinor: Money::toMinor('35000'),
            actor: 'cfo',
        );
        $this->assertTrue($roll['closed_fy']->is_closed);
        $this->assertSame(Money::toMinor('95000'), $roll['net_profit_minor']);

        // Historical FY 2026-27 Balance Sheet remains intact
        $bsOld = $this->reports->getBalanceSheet($this->companyId, $this->fyId, closingStockMinor: Money::toMinor('35000'));
        $this->assertTrue($bsOld['is_balanced']);
        $this->assertSame(Money::toMinor('695400'), $bsOld['total_assets_minor']);

        // New FY 2027-28 starts balanced with ₹35,000 Inventory + ₹95,000 Retained Earnings + ₹5,00,000 Capital
        $bsNew = $this->reports->getBalanceSheet($this->companyId, $roll['next_fy']->id);
        $this->assertTrue($bsNew['is_balanced']);
        $this->assertSame(Money::toMinor('695400'), $bsNew['total_assets_minor']);

        $check = $this->audit->verifyChain($this->companyId);
        $this->assertTrue($check['valid'], $check['message']);
    }

    public function test_api_v1_and_web_dashboard_endpoints(): void
    {
        $this->actingAsNewUser();

        $createRes = $this->postJson('/api/v1/companies', [
            'code' => 'ZEST',
            'name' => 'Zest Digital Services',
            'state_code' => '29',
        ]);
        $createRes->assertCreated();
        $cid = $createRes->json('data.company.id');
        $bid = $createRes->json('data.branch.id');
        $fyId = $createRes->json('data.financial_year.id');
        $cashId = $createRes->json('data.accounts.1001');
        $capId = $createRes->json('data.accounts.3001');

        $vRes = $this->postJson("/api/v1/companies/{$cid}/vouchers", [
            'branch_id' => $bid,
            'financial_year_id' => $fyId,
            'voucher_type' => 'RECEIPT',
            'voucher_date' => '2026-04-01',
            'narration' => 'API Capital Deposit',
            'lines' => [
                ['account_id' => $cashId, 'entry_type' => 'DR', 'amount_minor' => 250000],
                ['account_id' => $capId, 'entry_type' => 'CR', 'amount_minor' => 250000],
            ],
        ]);
        $vRes->assertCreated();

        $bsRes = $this->getJson("/api/v1/companies/{$cid}/reports/balance-sheet?financial_year_id={$fyId}");
        $bsRes->assertOk()->assertJsonPath('data.is_balanced', true)->assertJsonPath('data.total_assets_minor', 250000);

        $auditRes = $this->getJson("/api/v1/companies/{$cid}/audit-verify");
        $auditRes->assertOk()->assertJsonPath('data.valid', true);
    }
}
