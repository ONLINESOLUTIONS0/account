<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Payroll\Services\PayrollStatutoryEngine;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase7PayrollTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private LedgerService $ledger;

    private PayrollStatutoryEngine $engine;

    private PayrollRunService $payroll;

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
        $this->ledger = app(LedgerService::class);
        $this->engine = app(PayrollStatutoryEngine::class);
        $this->payroll = app(PayrollRunService::class);
        $this->reports = app(FinancialReportService::class);

        $boot = $this->org->createCompany(
            code: 'PAYCO',
            name: 'India Payroll Works Pvt Ltd',
            stateCode: '27',
            hoGstin: '27AABCP9999A1Z5',
            actor: 'founder',
        );
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
    }

    public function test_statutory_pf_esic_pt_gratuity_and_tds_192_calculations(): void
    {
        // High-earning employee: Basic ₹90,000 + HRA 40% (₹36,000) + Conv ₹14,000 = ₹1,40,000/mo (₹16.8L/yr New Regime)
        $senior = $this->payroll->createEmployee(
            $this->companyId,
            $this->branchId,
            'EMP-SR1',
            'Ananya Deshmukh',
            '2026-04-01',
            'VP Engineering',
            pan: 'ABCPD1234E',
            uan: '100112233445',
            taxRegime: 'NEW',
        );
        $this->payroll->assignSalaryStructure($this->companyId, $senior->id, '2026-04-01', [
            ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor('90000')],
            ['head_code' => 'HRA', 'percentage_bps' => 4000],
            ['head_code' => 'CONV', 'monthly_amount_minor' => Money::toMinor('14000')],
        ]);
        $this->assertSame(Money::toMinor('1680000'), $senior->fresh()->annual_ctc_minor);

        // ESIC-eligible retail employee: Basic ₹12,000 + HRA 40% (₹4,800) + Conv ₹1,200 = ₹18,000/mo <= ₹21,000 cap
        $staff = $this->payroll->createEmployee(
            $this->companyId,
            $this->branchId,
            'EMP-JR1',
            'Vikram Joshi',
            '2026-04-01',
            'Store Executive',
            esicIpNumber: '3100998877',
            taxRegime: 'NEW',
        );
        $this->payroll->assignSalaryStructure($this->companyId, $staff->id, '2026-04-01', [
            ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor('12000')],
            ['head_code' => 'HRA', 'percentage_bps' => 4000],
            ['head_code' => 'CONV', 'monthly_amount_minor' => Money::toMinor('1200')],
        ]);

        // Test February PT slab rule (₹300 instead of ₹200)
        $this->assertSame(Money::toMinor('200'), $this->engine->computeProfessionalTaxMinor(Money::toMinor('18000'), '2026-04'));
        $this->assertSame(Money::toMinor('300'), $this->engine->computeProfessionalTaxMinor(Money::toMinor('18000'), '2027-02'));

        $run = $this->payroll->runMonthlyPayroll($this->companyId, $this->fyId, '2026-04', '2026-04-30', postJournal: true);
        $this->assertSame(2, $run->employee_count);
        $this->assertSame('POSTED', $run->status);

        $srSlip = $run->payslips->firstWhere('employee_id', $senior->id);
        $this->assertSame(Money::toMinor('140000'), $srSlip->gross_earnings_minor);
        $this->assertSame(Money::toMinor('1800'), $srSlip->pf_employee_minor); // 12% of ₹15,000 cap
        $this->assertSame(0, $srSlip->esic_employee_minor); // > ₹21,000
        $this->assertSame(Money::toMinor('200'), $srSlip->professional_tax_minor);
        $this->assertGreaterThan(0, $srSlip->tds_192_minor);
        $this->assertGreaterThan(0, $srSlip->gratuity_accrual_minor);
        $this->assertStringStartsWith('Rupees ', $srSlip->payslip_payload_json['net_pay_words']);

        $jrSlip = $run->payslips->firstWhere('employee_id', $staff->id);
        $this->assertSame(Money::toMinor('18000'), $jrSlip->gross_earnings_minor);
        $this->assertSame(Money::toMinor('1440'), $jrSlip->pf_employee_minor); // 12% of ₹12,000
        $this->assertSame(Money::toMinor('135'), $jrSlip->esic_employee_minor); // 0.75% of ₹18,000
        $this->assertSame(Money::toMinor('585'), $jrSlip->esic_employer_minor); // 3.25% of ₹18,000
        $this->assertSame(0, $jrSlip->tds_192_minor); // Exempt under ₹12L New Regime

        $tb = $this->reports->getTrialBalance($this->companyId, $this->fyId);
        $this->assertTrue($tb['is_balanced']);
    }

    public function test_attendance_lop_proration_overtime_bank_payout_and_statutory_remittance(): void
    {
        $cc = $this->ledger->createCostCentre($this->companyId, 'OPS', 'Operations Team', branchId: $this->branchId);

        $emp = $this->payroll->createEmployee(
            $this->companyId,
            $this->branchId,
            'EMP-ATT1',
            'Meera Nair',
            '2026-04-01',
            costCentreId: $cc->id,
        );
        $this->payroll->assignSalaryStructure($this->companyId, $emp->id, '2026-04-01', [
            ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor('20000')],
            ['head_code' => 'HRA', 'percentage_bps' => 5000], // ₹10,000
        ]);

        // April (30 days): 3 LOP days => 27/30 = 90% => Basic ₹18,000 + HRA ₹9,000 = ₹27,000 + 5 hrs OT @ ₹200 = ₹28,000 Gross
        $this->payroll->recordAttendance($this->companyId, $this->branchId, $this->fyId, $emp->id, '2026-04', 30, 27, 3, overtimeHours: 5, overtimeRateMinor: Money::toMinor('200'));

        $run = $this->payroll->runMonthlyPayroll($this->companyId, $this->fyId, '2026-04', '2026-04-30', postJournal: true);
        $slip = $run->payslips->first();

        $this->assertSame(Money::toMinor('28000'), $slip->gross_earnings_minor);
        $this->assertSame('27.00', $slip->payable_days);

        // Pay net salaries via Bank 1002
        $paidRun = $this->payroll->paySalariesViaBank($this->companyId, $run->id, $this->accounts['1002'], '2026-05-01');
        $this->assertSame('PAID', $paidRun->status);
        $this->assertSame('PAID', $paidRun->payslips->first()->payment_status);

        // Remit PF Payable via Bank 1002
        $pfTotal = $slip->pf_employee_minor + $slip->pf_employer_minor;
        $remit = $this->payroll->remitStatutoryDues($this->companyId, $this->branchId, $this->fyId, 'PF', $pfTotal, $this->accounts['1002'], '2026-05-10', 'ECR-APR-2026');
        $this->assertSame('PF', $remit['statutory_type']);

        $bs = $this->reports->getBalanceSheet($this->companyId, $this->fyId);
        $this->assertTrue($bs['is_balanced']);
    }

    public function test_phase7_http_api_endpoints(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $this->postJson("/api/v1/companies/{$this->companyId}/payroll/seed-heads")
            ->assertCreated();

        $empRes = $this->postJson("/api/v1/companies/{$this->companyId}/employees", [
            'branch_id' => $this->branchId,
            'employee_code' => 'API-E01',
            'full_name' => 'API Test Employee',
            'date_of_joining' => '2026-04-01',
            'designation' => 'Analyst',
        ])->assertCreated();
        $empId = (int) $empRes->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/employees/{$empId}/structure", [
            'effective_from' => '2026-04-01',
            'components' => [
                ['head_code' => 'BASIC', 'monthly_amount_minor' => Money::toMinor('15000')],
                ['head_code' => 'HRA', 'percentage_bps' => 4000],
            ],
        ])->assertCreated();

        $this->postJson("/api/v1/companies/{$this->companyId}/payroll/attendance", [
            'branch_id' => $this->branchId,
            'financial_year_id' => $this->fyId,
            'employee_id' => $empId,
            'pay_period' => '2026-04',
            'calendar_days' => 30,
            'days_worked' => 30,
        ])->assertCreated();

        $runRes = $this->postJson("/api/v1/companies/{$this->companyId}/payroll/runs", [
            'financial_year_id' => $this->fyId,
            'pay_period' => '2026-04',
            'run_date' => '2026-04-30',
        ])->assertCreated()->assertJsonPath('data.status', 'POSTED');
        $runId = (int) $runRes->json('data.id');

        $this->postJson("/api/v1/companies/{$this->companyId}/payroll/runs/{$runId}/pay", [
            'bank_ledger_account_id' => $this->accounts['1002'],
            'payment_date' => '2026-05-01',
        ])->assertOk()->assertJsonPath('data.status', 'PAID');

        $this->getJson("/api/v1/companies/{$this->companyId}/payroll")
            ->assertOk()
            ->assertJsonPath('data.summary.active_employees_count', 1);
    }
}
