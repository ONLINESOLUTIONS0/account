<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Payroll\Models\Employee;
use App\Domains\Payroll\Models\PayrollAttendanceRecord;
use App\Domains\Payroll\Models\PayrollRun;
use App\Domains\Payroll\Models\Payslip;
use App\Domains\Payroll\Models\PayslipLine;
use App\Domains\Payroll\Models\SalaryStructureItem;
use Illuminate\Support\Facades\DB;

/**
 * Manages Employee Masters, Salary Structures, Monthly Attendance, Atomic Payroll Runs,
 * Payslip Payloads, Salary Bank Disbursement, and Statutory Remittances (PF/ESIC/PT/TDS 192).
 */
final class PayrollRunService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PayrollStatutoryEngine $engine,
        private readonly ChequeAndUpiService $chequeUpi,
        private readonly AuditLogService $auditLog,
    ) {}

    public function createEmployee(
        int $companyId,
        int $branchId,
        string $employeeCode,
        string $fullName,
        string $dateOfJoining,
        ?string $designation = null,
        ?string $department = null,
        ?string $pan = null,
        ?string $uan = null,
        ?string $esicIpNumber = null,
        ?string $bankName = null,
        ?string $bankAccountNo = null,
        ?string $ifscCode = null,
        string $taxRegime = 'NEW',
        bool $pfApplicable = true,
        bool $pfWageCapRestricted = true,
        bool $esicApplicable = true,
        bool $ptApplicable = true,
        bool $gratuityApplicable = true,
        ?int $costCentreId = null,
        string $actor = 'system',
    ): Employee {
        return DB::transaction(function () use (
            $companyId, $branchId, $employeeCode, $fullName, $dateOfJoining,
            $designation, $department, $pan, $uan, $esicIpNumber,
            $bankName, $bankAccountNo, $ifscCode, $taxRegime,
            $pfApplicable, $pfWageCapRestricted, $esicApplicable, $ptApplicable, $gratuityApplicable,
            $costCentreId, $actor
        ): Employee {
            Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
            if ($costCentreId !== null) {
                CostCentre::query()->where('company_id', $companyId)->findOrFail($costCentreId);
            }

            $emp = Employee::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'cost_centre_id' => $costCentreId,
                'employee_code' => strtoupper(trim($employeeCode)),
                'full_name' => trim($fullName),
                'designation' => $designation ? trim($designation) : null,
                'department' => $department ? trim($department) : null,
                'date_of_joining' => $dateOfJoining,
                'pan' => $pan ? strtoupper(trim($pan)) : null,
                'uan' => $uan ? trim($uan) : null,
                'esic_ip_number' => $esicIpNumber ? trim($esicIpNumber) : null,
                'bank_name' => $bankName ? trim($bankName) : null,
                'bank_account_no' => $bankAccountNo ? trim($bankAccountNo) : null,
                'ifsc_code' => $ifscCode ? strtoupper(trim($ifscCode)) : null,
                'tax_regime' => strtoupper(trim($taxRegime)) === 'OLD' ? 'OLD' : 'NEW',
                'pf_applicable' => $pfApplicable,
                'pf_wage_cap_restricted' => $pfWageCapRestricted,
                'esic_applicable' => $esicApplicable,
                'pt_applicable' => $ptApplicable,
                'gratuity_applicable' => $gratuityApplicable,
                'status' => 'ACTIVE',
            ]);

            $this->auditLog->append($companyId, 'EMPLOYEE', $emp->id, 'CREATE', $actor, after: $emp->toArray());

            return $emp;
        });
    }

    /**
     * @param list<array{head_code:string, monthly_amount_minor?:int, percentage_bps?:int}> $components
     * @return list<SalaryStructureItem>
     */
    public function assignSalaryStructure(
        int $companyId,
        int $employeeId,
        string $effectiveFrom,
        array $components,
    ): array {
        return DB::transaction(function () use ($companyId, $employeeId, $effectiveFrom, $components): array {
            $emp = Employee::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($employeeId);
            $heads = $this->engine->seedStandardPayHeads($companyId);

            SalaryStructureItem::query()
                ->where('employee_id', $emp->id)
                ->update(['is_active' => false]);

            $saved = [];
            $monthlyCtcEarnings = 0;
            $basicMonthly = 0;

            foreach ($components as $comp) {
                $code = strtoupper(trim((string) $comp['head_code']));
                $head = $heads[$code] ?? throw new AccountingValidationException("Pay head '{$code}' not found.");
                $amt = (int) ($comp['monthly_amount_minor'] ?? 0);
                $bps = (int) ($comp['percentage_bps'] ?? 0);

                $row = SalaryStructureItem::query()->updateOrCreate(
                    ['employee_id' => $emp->id, 'pay_head_id' => $head->id, 'effective_from' => $effectiveFrom],
                    [
                        'company_id' => $companyId,
                        'monthly_amount_minor' => $amt,
                        'percentage_bps' => $bps,
                        'is_active' => true,
                    ]
                );
                $saved[] = $row;

                if ($head->statutory_category === 'BASIC') {
                    $basicMonthly = $amt;
                }
            }

            foreach ($saved as $row) {
                $head = $row->payHead;
                if ($head->head_type !== 'EARNING') {
                    continue;
                }
                if ($head->calculation_type === 'PCT_OF_BASIC') {
                    $pct = $row->percentage_bps > 0 ? $row->percentage_bps : $head->default_rate_bps;
                    $monthlyCtcEarnings += (int) round(($basicMonthly * $pct) / 10000);
                } else {
                    $monthlyCtcEarnings += $row->monthly_amount_minor;
                }
            }

            $emp->annual_ctc_minor = $monthlyCtcEarnings * 12;
            $emp->save();

            return $saved;
        });
    }

    public function recordAttendance(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $employeeId,
        string $payPeriod,
        int $calendarDays,
        string|int|float $daysWorked,
        string|int|float $lopDays = 0,
        string|int|float $paidLeaveDays = 0,
        string|int|float $overtimeHours = 0,
        int $overtimeRateMinor = 0,
        ?string $notes = null,
    ): PayrollAttendanceRecord {
        if (! preg_match('/^\d{4}-\d{2}$/', $payPeriod)) {
            throw new AccountingValidationException("pay_period must be YYYY-MM, got {$payPeriod}");
        }
        Employee::query()->where('company_id', $companyId)->findOrFail($employeeId);

        return PayrollAttendanceRecord::query()->updateOrCreate(
            ['employee_id' => $employeeId, 'pay_period' => $payPeriod],
            [
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'calendar_days' => $calendarDays,
                'days_worked' => bcadd((string) $daysWorked, '0', 2),
                'paid_leave_days' => bcadd((string) $paidLeaveDays, '0', 2),
                'lop_days' => bcadd((string) $lopDays, '0', 2),
                'overtime_hours' => bcadd((string) $overtimeHours, '0', 2),
                'overtime_rate_minor' => max(0, $overtimeRateMinor),
                'notes' => $notes,
            ]
        );
    }

    /**
     * Execute Monthly Payroll Run, compute all employee Payslips, and post ONE balanced GL Journal Voucher.
     */
    public function runMonthlyPayroll(
        int $companyId,
        int $financialYearId,
        string $payPeriod,
        string $runDate,
        ?int $branchId = null,
        bool $postJournal = true,
        string $actor = 'system',
    ): PayrollRun {
        if (! preg_match('/^\d{4}-\d{2}$/', $payPeriod)) {
            throw new AccountingValidationException("pay_period must be YYYY-MM, got {$payPeriod}");
        }

        return DB::transaction(function () use ($companyId, $financialYearId, $payPeriod, $runDate, $branchId, $postJournal, $actor): PayrollRun {
            $company = Company::query()->findOrFail($companyId);
            FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            $accs = $this->engine->ensurePayrollAccounts($companyId);
            $payHeads = $this->engine->seedStandardPayHeads($companyId);

            $empQuery = Employee::query()
                ->where('company_id', $companyId)
                ->where('status', 'ACTIVE')
                ->where('date_of_joining', '<=', date('Y-m-t', strtotime($payPeriod.'-01')))
                ->with(['structureItems' => fn ($q) => $q->where('is_active', true)->with('payHead')])
                ->orderBy('employee_code');
            if ($branchId !== null) {
                $empQuery->where('branch_id', $branchId);
            }
            $employees = $empQuery->get();
            if ($employees->isEmpty()) {
                throw new AccountingValidationException("No active employees eligible for payroll period {$payPeriod}.");
            }

            $runSeq = PayrollRun::query()->where('company_id', $companyId)->count() + 1;
            $runNo = sprintf('PR/%s/%04d', str_replace('-', '', $payPeriod), $runSeq);

            $run = PayrollRun::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'run_no' => $runNo,
                'pay_period' => $payPeriod,
                'run_date' => $runDate,
                'status' => 'DRAFT',
                'actor' => $actor,
            ]);

            $totGross = $totEeDed = $totErStat = $totNet = 0;
            $pfTotal = $esicTotal = $ptTotal = $tdsTotal = $gratuityTotal = 0;
            $salaryExpByCostCentre = [];
            $statExpByCostCentre = [];
            $otherDedAccounts = [];
            $postingBranchId = $branchId ?? $employees->first()->branch_id;
            $processedCount = 0;

            foreach ($employees as $emp) {
                $already = Payslip::query()->where('employee_id', $emp->id)->where('pay_period', $payPeriod)->exists();
                if ($already) {
                    throw new AccountingValidationException("Payslip already generated for {$emp->employee_code} in {$payPeriod}.");
                }
                if ($emp->structureItems->isEmpty()) {
                    continue;
                }

                $att = PayrollAttendanceRecord::query()
                    ->where('employee_id', $emp->id)
                    ->where('pay_period', $payPeriod)
                    ->first();

                $calc = $this->engine->computePayslipBreakdown($emp, $emp->structureItems, $payHeads, $att, $payPeriod);
                if ($calc['gross_earnings_minor'] <= 0) {
                    continue;
                }

                $processedCount++;
                $totGross += $calc['gross_earnings_minor'];
                $totEeDed += $calc['total_deductions_minor'];
                $totErStat += $calc['employer_stat_total_minor'];
                $totNet += $calc['net_pay_minor'];

                $pfTotal += $calc['pf_employee_minor'] + $calc['pf_employer_minor'];
                $esicTotal += $calc['esic_employee_minor'] + $calc['esic_employer_minor'];
                $ptTotal += $calc['professional_tax_minor'];
                $tdsTotal += $calc['tds_192_minor'];
                $gratuityTotal += $calc['gratuity_accrual_minor'];

                $ccKey = (int) ($emp->cost_centre_id ?? 0);
                $salaryExpByCostCentre[$ccKey] = ($salaryExpByCostCentre[$ccKey] ?? 0) + $calc['gross_earnings_minor'];
                $statExpByCostCentre[$ccKey] = ($statExpByCostCentre[$ccKey] ?? 0) + $calc['employer_stat_total_minor'];

                foreach ($calc['other_deduction_accounts'] as $accId => $amt) {
                    $otherDedAccounts[$accId] = ($otherDedAccounts[$accId] ?? 0) + $amt;
                }

                $payload = [
                    'company_name' => $company->name,
                    'run_no' => $runNo,
                    'pay_period' => $payPeriod,
                    'employee_code' => $emp->employee_code,
                    'full_name' => $emp->full_name,
                    'designation' => $emp->designation,
                    'pan' => $emp->pan,
                    'uan' => $emp->uan,
                    'tax_regime' => $emp->tax_regime,
                    'calendar_days' => $calc['calendar_days'],
                    'payable_days' => $calc['payable_days'],
                    'gross_earnings_minor' => $calc['gross_earnings_minor'],
                    'total_deductions_minor' => $calc['total_deductions_minor'],
                    'net_pay_minor' => $calc['net_pay_minor'],
                    'net_pay_words' => $this->chequeUpi->formatIndianRupeesWords($calc['net_pay_minor']),
                    'lines' => $calc['lines'],
                ];

                $slip = Payslip::query()->create([
                    'company_id' => $companyId,
                    'payroll_run_id' => $run->id,
                    'employee_id' => $emp->id,
                    'pay_period' => $payPeriod,
                    'calendar_days' => $calc['calendar_days'],
                    'payable_days' => $calc['payable_days'],
                    'gross_earnings_minor' => $calc['gross_earnings_minor'],
                    'pf_employee_minor' => $calc['pf_employee_minor'],
                    'pf_employer_minor' => $calc['pf_employer_minor'],
                    'esic_employee_minor' => $calc['esic_employee_minor'],
                    'esic_employer_minor' => $calc['esic_employer_minor'],
                    'professional_tax_minor' => $calc['professional_tax_minor'],
                    'tds_192_minor' => $calc['tds_192_minor'],
                    'gratuity_accrual_minor' => $calc['gratuity_accrual_minor'],
                    'other_deductions_minor' => $calc['other_deductions_minor'],
                    'total_deductions_minor' => $calc['total_deductions_minor'],
                    'net_pay_minor' => $calc['net_pay_minor'],
                    'payment_status' => 'UNPAID',
                    'payslip_payload_json' => $payload,
                ]);

                foreach ($calc['lines'] as $line) {
                    PayslipLine::query()->create(['payslip_id' => $slip->id, ...$line]);
                }
            }

            if ($processedCount === 0) {
                throw new AccountingValidationException("No employees with active salary structures produced payable earnings in {$payPeriod}.");
            }

            $voucherId = null;
            if ($postJournal && $totGross > 0) {
                $vLines = [];
                foreach ($salaryExpByCostCentre as $ccId => $amt) {
                    if ($amt > 0) {
                        $vLines[] = new VoucherLineData($accs['salaries_exp_id'], 'DR', $amt, $ccId > 0 ? $ccId : null, lineNarration: "Gross Salaries ({$payPeriod})");
                    }
                }
                foreach ($statExpByCostCentre as $ccId => $amt) {
                    if ($amt > 0) {
                        $vLines[] = new VoucherLineData($accs['stat_exp_id'], 'DR', $amt, $ccId > 0 ? $ccId : null, lineNarration: "Employer PF/ESIC/Gratuity ({$payPeriod})");
                    }
                }
                if ($totNet > 0) {
                    $vLines[] = new VoucherLineData($accs['salary_payable_id'], 'CR', $totNet, lineNarration: "Net Salary Payable ({$payPeriod})");
                }
                if ($pfTotal > 0) {
                    $vLines[] = new VoucherLineData($accs['pf_payable_id'], 'CR', $pfTotal, lineNarration: "EPF EE+ER Payable ({$payPeriod})");
                }
                if ($esicTotal > 0) {
                    $vLines[] = new VoucherLineData($accs['esic_payable_id'], 'CR', $esicTotal, lineNarration: "ESIC EE+ER Payable ({$payPeriod})");
                }
                if ($ptTotal > 0) {
                    $vLines[] = new VoucherLineData($accs['pt_payable_id'], 'CR', $ptTotal, lineNarration: "Professional Tax Payable ({$payPeriod})");
                }
                if ($tdsTotal > 0) {
                    $vLines[] = new VoucherLineData($accs['tds_payable_id'], 'CR', $tdsTotal, lineNarration: "TDS Sec 192 Payable ({$payPeriod})");
                }
                if ($gratuityTotal > 0) {
                    $vLines[] = new VoucherLineData($accs['gratuity_prov_id'], 'CR', $gratuityTotal, lineNarration: "Monthly Gratuity Accrual ({$payPeriod})");
                }
                foreach ($otherDedAccounts as $accId => $amt) {
                    if ($amt > 0) {
                        $vLines[] = new VoucherLineData((int) $accId, 'CR', $amt, lineNarration: "Payroll Deductions / Recoveries ({$payPeriod})");
                    }
                }

                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $postingBranchId,
                    financialYearId: $financialYearId,
                    voucherType: 'JOURNAL',
                    voucherDate: $runDate,
                    lines: $vLines,
                    narration: "Payroll Accrual {$runNo} ({$payPeriod}) for {$processedCount} employees",
                    referenceNo: $runNo,
                    postImmediately: true,
                    actor: $actor,
                );
                $voucherId = $voucher->id;
            }

            $run->employee_count = $processedCount;
            $run->total_gross_minor = $totGross;
            $run->total_ee_deductions_minor = $totEeDed;
            $run->total_employer_stat_minor = $totErStat;
            $run->total_net_pay_minor = $totNet;
            $run->status = $postJournal ? 'POSTED' : 'DRAFT';
            $run->salary_journal_voucher_id = $voucherId;
            $run->save();

            $this->auditLog->append($companyId, 'PAYROLL_RUN', $run->id, $run->status, $actor, after: [
                'run_no' => $runNo,
                'employees' => $processedCount,
                'gross_minor' => $totGross,
                'net_pay_minor' => $totNet,
            ]);

            return $run->fresh(['payslips.employee', 'payslips.lines', 'salaryJournalVoucher']);
        });
    }

    public function paySalariesViaBank(
        int $companyId,
        int $payrollRunId,
        int $bankLedgerAccountId,
        string $paymentDate,
        ?string $referenceNo = null,
        string $actor = 'system',
    ): PayrollRun {
        return DB::transaction(function () use ($companyId, $payrollRunId, $bankLedgerAccountId, $paymentDate, $referenceNo, $actor): PayrollRun {
            $run = PayrollRun::query()->where('company_id', $companyId)->with('payslips')->lockForUpdate()->findOrFail($payrollRunId);
            if ($run->status !== 'POSTED') {
                throw new AccountingValidationException("Payroll run {$run->run_no} must be POSTED before bank disbursement (current: {$run->status}).");
            }
            Account::query()->where('company_id', $companyId)->findOrFail($bankLedgerAccountId);
            $accs = $this->engine->ensurePayrollAccounts($companyId);

            $branchId = $run->branch_id ?? (int) Branch::query()->where('company_id', $companyId)->value('id');

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $run->financial_year_id,
                voucherType: 'PAYMENT',
                voucherDate: $paymentDate,
                lines: [
                    new VoucherLineData($accs['salary_payable_id'], 'DR', $run->total_net_pay_minor, lineNarration: "Net salary payout {$run->run_no}"),
                    new VoucherLineData($bankLedgerAccountId, 'CR', $run->total_net_pay_minor, lineNarration: "Bank NEFT salary transfer {$run->pay_period}"),
                ],
                narration: "Salary Bank Disbursement for {$run->run_no} ({$run->pay_period})",
                referenceNo: $referenceNo ?? $run->run_no,
                postImmediately: true,
                actor: $actor,
            );

            $run->status = 'PAID';
            $run->payout_voucher_id = $voucher->id;
            $run->save();

            Payslip::query()->where('payroll_run_id', $run->id)->update(['payment_status' => 'PAID']);

            return $run->fresh(['payslips.employee', 'payoutVoucher']);
        });
    }

    public function remitStatutoryDues(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $statutoryType,
        int $amountMinor,
        int $bankLedgerAccountId,
        string $paymentDate,
        string $challanRef,
        string $actor = 'system',
    ): array {
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('Remittance amount_minor must be > 0.');
        }

        $accs = $this->engine->ensurePayrollAccounts($companyId);
        $targetAccountId = match (strtoupper(trim($statutoryType))) {
            'PF', 'EPF' => $accs['pf_payable_id'],
            'ESIC' => $accs['esic_payable_id'],
            'PT' => $accs['pt_payable_id'],
            'TDS_192' => $accs['tds_payable_id'],
            default => throw new AccountingValidationException("Unsupported statutory_type: {$statutoryType}"),
        };

        $voucher = $this->ledger->createVoucher(
            companyId: $companyId,
            branchId: $branchId,
            financialYearId: $financialYearId,
            voucherType: 'PAYMENT',
            voucherDate: $paymentDate,
            lines: [
                new VoucherLineData($targetAccountId, 'DR', $amountMinor, lineNarration: "{$statutoryType} Remittance Challan {$challanRef}"),
                new VoucherLineData($bankLedgerAccountId, 'CR', $amountMinor, lineNarration: "{$statutoryType} Remittance Challan {$challanRef}"),
            ],
            narration: "Statutory {$statutoryType} Challan Payment ({$challanRef})",
            referenceNo: $challanRef,
            postImmediately: true,
            actor: $actor,
        );

        return ['statutory_type' => strtoupper(trim($statutoryType)), 'amount_minor' => $amountMinor, 'voucher' => $voucher];
    }

    public function getPayrollSummaryReport(int $companyId): array
    {
        $employees = Employee::query()
            ->where('company_id', $companyId)
            ->with(['branch', 'costCentre'])
            ->orderBy('employee_code')
            ->get();

        $runs = PayrollRun::query()
            ->where('company_id', $companyId)
            ->with('payslips.employee')
            ->orderByDesc('pay_period')
            ->orderByDesc('id')
            ->limit(24)
            ->get();

        $payslips = Payslip::query()
            ->where('company_id', $companyId)
            ->with(['employee', 'lines'])
            ->orderByDesc('pay_period')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $latestRun = $runs->first();

        return [
            'summary' => [
                'active_employees_count' => $employees->where('status', 'ACTIVE')->count(),
                'monthly_ctc_total_minor' => (int) round($employees->sum('annual_ctc_minor') / 12),
                'latest_period' => $latestRun?->pay_period,
                'latest_gross_minor' => $latestRun?->total_gross_minor ?? 0,
                'latest_net_pay_minor' => $latestRun?->total_net_pay_minor ?? 0,
                'latest_employer_stat_minor' => $latestRun?->total_employer_stat_minor ?? 0,
            ],
            'employees' => $employees,
            'runs' => $runs,
            'payslips' => $payslips,
        ];
    }
}
