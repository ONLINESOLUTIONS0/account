<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Services;

use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Organization\Models\Company;
use App\Domains\Payroll\Models\Employee;
use App\Domains\Payroll\Models\PayHead;
use App\Domains\Payroll\Models\PayrollAttendanceRecord;
use App\Domains\Payroll\Models\SalaryStructureItem;
use Illuminate\Support\Collection;

/**
 * Indian Statutory Payroll Calculation Engine: Attendance/LOP Proration, EPF (12% EE/ER + ₹15k wage cap),
 * ESIC (0.75% EE / 3.25% ER up to ₹21k gross), Professional Tax (Maharashtra slab incl. Feb ₹300),
 * Gratuity Act accrual (15/26 monthly), and Sec 192 Income Tax TDS (New & Old Regimes + Sec 87A + 4% Cess).
 */
final class PayrollStatutoryEngine
{
    /**
     * @return array{salaries_exp_id:int, stat_exp_id:int, salary_payable_id:int, pf_payable_id:int, esic_payable_id:int, pt_payable_id:int, gratuity_prov_id:int, tds_payable_id:int}
     */
    public function ensurePayrollAccounts(int $companyId): array
    {
        $company = Company::query()->findOrFail($companyId);
        $expGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_EXP')->firstOrFail();
        $empPayGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'EMP_PAY')->firstOrFail();
        $dutiesGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'DUTIES')->firstOrFail();
        $provGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'PROV')->firstOrFail();

        $mk = static function (string $code, string $name, int $groupId, string $normal, string $subtype) use ($companyId, $company): int {
            return Account::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $code],
                [
                    'group_id' => $groupId,
                    'name' => $name,
                    'normal_balance' => $normal,
                    'account_subtype' => $subtype,
                    'opening_balance_minor' => 0,
                    'opening_balance_type' => $normal,
                    'currency' => $company->base_currency,
                    'is_system' => true,
                    'is_active' => true,
                ]
            )->id;
        };

        return [
            'salaries_exp_id' => $mk('5202', 'Salaries & Wages', $expGroup->id, 'DR', 'PAYROLL_EXPENSE'),
            'stat_exp_id' => $mk('5207', 'Employer Statutory Contributions (PF/ESIC/Gratuity)', $expGroup->id, 'DR', 'PAYROLL_STAT_EXP'),
            'salary_payable_id' => $mk('2020', 'Salary Payable (Net Pay)', $empPayGroup->id, 'CR', 'SALARY_PAYABLE'),
            'pf_payable_id' => $mk('2021', 'EPF / PF Payable', $empPayGroup->id, 'CR', 'PF_PAYABLE'),
            'esic_payable_id' => $mk('2022', 'ESIC Payable', $empPayGroup->id, 'CR', 'ESIC_PAYABLE'),
            'pt_payable_id' => $mk('2023', 'Professional Tax Payable', $dutiesGroup->id, 'CR', 'PT_PAYABLE'),
            'gratuity_prov_id' => $mk('2024', 'Gratuity Provision / Payable', $provGroup->id, 'CR', 'GRATUITY_PROVISION'),
            'tds_payable_id' => $mk('2010', 'TDS Payable', $dutiesGroup->id, 'CR', 'TDS_PAYABLE'),
        ];
    }

    /**
     * @return array<string, PayHead>
     */
    public function seedStandardPayHeads(int $companyId): array
    {
        $accs = $this->ensurePayrollAccounts($companyId);

        $defs = [
            ['BASIC', 'Basic Salary', 'EARNING', 'BASIC', 'FLAT', 0, true, true, true, $accs['salaries_exp_id']],
            ['HRA', 'House Rent Allowance (HRA)', 'EARNING', 'HRA', 'PCT_OF_BASIC', 4000, true, false, true, $accs['salaries_exp_id']],
            ['CONV', 'Conveyance & Special Allowance', 'EARNING', 'CONVEYANCE', 'FLAT', 0, true, false, true, $accs['salaries_exp_id']],
            ['OT', 'Overtime & Incentives', 'EARNING', 'BONUS_OVERTIME', 'FLAT', 0, true, false, true, $accs['salaries_exp_id']],
            ['PF_EE', 'Employee Provident Fund (EPF 12%)', 'DEDUCTION', 'PF_EE', 'FORMULA_STATUTORY', 1200, false, false, false, $accs['pf_payable_id']],
            ['PF_ER', 'Employer Provident Fund (EPF 12%)', 'EMPLOYER_CONTRIBUTION', 'PF_ER', 'FORMULA_STATUTORY', 1200, false, false, false, $accs['pf_payable_id']],
            ['ESIC_EE', 'Employee ESIC (0.75%)', 'DEDUCTION', 'ESIC_EE', 'FORMULA_STATUTORY', 75, false, false, false, $accs['esic_payable_id']],
            ['ESIC_ER', 'Employer ESIC (3.25%)', 'EMPLOYER_CONTRIBUTION', 'ESIC_ER', 'FORMULA_STATUTORY', 325, false, false, false, $accs['esic_payable_id']],
            ['PT', 'Professional Tax (PT)', 'DEDUCTION', 'PT', 'FORMULA_STATUTORY', 0, false, false, false, $accs['pt_payable_id']],
            ['TDS_192', 'TDS on Salary (Sec 192)', 'DEDUCTION', 'TDS_192', 'FORMULA_STATUTORY', 0, false, false, false, $accs['tds_payable_id']],
            ['GRATUITY', 'Monthly Gratuity Accrual', 'EMPLOYER_CONTRIBUTION', 'GRATUITY', 'FORMULA_STATUTORY', 481, false, false, false, $accs['gratuity_prov_id']],
            ['LOAN_REC', 'Staff Advance / Loan Recovery', 'DEDUCTION', 'OTHER', 'FLAT', 0, false, false, false, $accs['salary_payable_id']],
        ];

        $map = [];
        foreach ($defs as [$code, $name, $type, $cat, $calc, $bps, $taxable, $pfWage, $esicWage, $accId]) {
            $map[$code] = PayHead::query()->firstOrCreate(
                ['company_id' => $companyId, 'code' => $code],
                [
                    'name' => $name,
                    'head_type' => $type,
                    'statutory_category' => $cat,
                    'calculation_type' => $calc,
                    'default_rate_bps' => $bps,
                    'is_taxable_income' => $taxable,
                    'affects_pf_wage' => $pfWage,
                    'affects_esic_wage' => $esicWage,
                    'ledger_account_id' => $accId,
                    'is_system' => true,
                    'is_active' => true,
                ]
            );
        }

        return $map;
    }

    /**
     * @param Collection<int, SalaryStructureItem> $structureItems
     * @param array<string, PayHead> $payHeads
     * @return array<string, mixed>
     */
    public function computePayslipBreakdown(
        Employee $employee,
        Collection $structureItems,
        array $payHeads,
        ?PayrollAttendanceRecord $attendance,
        string $payPeriod,
    ): array {
        $calendarDays = $attendance?->calendar_days ?? (int) date('t', strtotime($payPeriod.'-01'));
        $lopDaysStr = $attendance ? (string) $attendance->lop_days : '0.00';
        $payableDaysStr = bcsub((string) $calendarDays, $lopDaysStr, 2);
        if (bccomp($payableDaysStr, '0', 2) < 0) {
            $payableDaysStr = '0.00';
        }
        $prorateRatio = bcdiv($payableDaysStr, (string) max(1, $calendarDays), 8);

        $lineItems = [];
        $basicEarned = 0;
        $grossEarnings = 0;
        $pfWage = 0;
        $esicWage = 0;
        $otherDeductions = 0;

        // Pass 1: Resolve Basic Salary (prorated) first so PCT_OF_BASIC components calculate from earned Basic.
        $nonBasicItems = [];
        foreach ($structureItems as $item) {
            $head = $item->payHead;
            if ($head->statutory_category === 'BASIC') {
                $earned = $this->roundHalfUpInt(bcmul((string) $item->monthly_amount_minor, $prorateRatio, 6));
                $basicEarned += $earned;
                $grossEarnings += $earned;
                if ($head->affects_pf_wage) {
                    $pfWage += $earned;
                }
                if ($head->affects_esic_wage) {
                    $esicWage += $earned;
                }
                if ($earned > 0) {
                    $lineItems[] = $this->formatLine($head, $earned);
                }
            } else {
                $nonBasicItems[] = $item;
            }
        }

        // Pass 2: Remaining Earnings & Custom Deductions
        $otherDeductionAccountAmounts = [];
        foreach ($nonBasicItems as $item) {
            $head = $item->payHead;
            if ($head->calculation_type === 'FORMULA_STATUTORY') {
                continue;
            }

            if ($head->calculation_type === 'PCT_OF_BASIC') {
                $pctBps = $item->percentage_bps > 0 ? $item->percentage_bps : $head->default_rate_bps;
                $amt = $this->roundHalfUpInt(bcdiv(bcmul((string) $basicEarned, (string) $pctBps, 6), '10000', 6));
            } else {
                $rawAmt = $item->monthly_amount_minor;
                $amt = $head->head_type === 'EARNING'
                    ? $this->roundHalfUpInt(bcmul((string) $rawAmt, $prorateRatio, 6))
                    : $rawAmt;
            }

            if ($amt <= 0) {
                continue;
            }

            if ($head->head_type === 'EARNING') {
                $grossEarnings += $amt;
                if ($head->affects_pf_wage) {
                    $pfWage += $amt;
                }
                if ($head->affects_esic_wage) {
                    $esicWage += $amt;
                }
            } elseif ($head->head_type === 'DEDUCTION') {
                $otherDeductions += $amt;
                $otherDeductionAccountAmounts[$head->ledger_account_id] = ($otherDeductionAccountAmounts[$head->ledger_account_id] ?? 0) + $amt;
            }
            $lineItems[] = $this->formatLine($head, $amt);
        }

        // Overtime Earnings from Attendance
        if ($attendance !== null && bccomp((string) $attendance->overtime_hours, '0', 2) > 0) {
            $otRate = $attendance->overtime_rate_minor;
            if ($otRate <= 0 && $grossEarnings > 0) {
                $otRate = $this->roundHalfUpInt(bcdiv((string) ($grossEarnings * 2), (string) ($calendarDays * 8), 6));
            }
            $otMinor = $this->roundHalfUpInt(bcmul((string) $attendance->overtime_hours, (string) $otRate, 6));
            if ($otMinor > 0 && isset($payHeads['OT'])) {
                $grossEarnings += $otMinor;
                $esicWage += $otMinor;
                $lineItems[] = $this->formatLine($payHeads['OT'], $otMinor);
            }
        }

        // Statutory EPF (12% EE + 12% ER, optional ₹15,000 EPFO wage cap)
        $pfEe = 0;
        $pfEr = 0;
        if ($employee->pf_applicable && $pfWage > 0) {
            $cappedPfWage = $employee->pf_wage_cap_restricted ? min(1500000, $pfWage) : $pfWage;
            $pfEe = $this->roundHalfUpInt(bcdiv(bcmul((string) $cappedPfWage, '1200', 6), '10000', 6));
            $pfEr = $this->roundHalfUpInt(bcdiv(bcmul((string) $cappedPfWage, '1200', 6), '10000', 6));
            if ($pfEe > 0 && isset($payHeads['PF_EE'])) {
                $lineItems[] = $this->formatLine($payHeads['PF_EE'], $pfEe);
            }
            if ($pfEr > 0 && isset($payHeads['PF_ER'])) {
                $lineItems[] = $this->formatLine($payHeads['PF_ER'], $pfEr);
            }
        }

        // Statutory ESIC (eligible only when monthly gross <= ₹21,000)
        $esicEe = 0;
        $esicEr = 0;
        if ($employee->esic_applicable && $grossEarnings > 0 && $grossEarnings <= 2100000) {
            $baseEsic = max($esicWage, $grossEarnings);
            $esicEe = $this->roundHalfUpInt(bcdiv(bcmul((string) $baseEsic, '75', 6), '10000', 6));
            $esicEr = $this->roundHalfUpInt(bcdiv(bcmul((string) $baseEsic, '325', 6), '10000', 6));
            if ($esicEe > 0 && isset($payHeads['ESIC_EE'])) {
                $lineItems[] = $this->formatLine($payHeads['ESIC_EE'], $esicEe);
            }
            if ($esicEr > 0 && isset($payHeads['ESIC_ER'])) {
                $lineItems[] = $this->formatLine($payHeads['ESIC_ER'], $esicEr);
            }
        }

        // Professional Tax (PT)
        $ptMinor = $employee->pt_applicable
            ? $this->computeProfessionalTaxMinor($grossEarnings, $payPeriod, $employee->pt_state_code)
            : 0;
        if ($ptMinor > 0 && isset($payHeads['PT'])) {
            $lineItems[] = $this->formatLine($payHeads['PT'], $ptMinor);
        }

        // Sec 192 Income Tax TDS
        $tdsMinor = $this->computeMonthlyTds192Minor($grossEarnings, $pfEe, $employee->tax_regime);
        if ($tdsMinor > 0 && isset($payHeads['TDS_192'])) {
            $lineItems[] = $this->formatLine($payHeads['TDS_192'], $tdsMinor);
        }

        // Monthly Gratuity Provision: Basic * 15 / (26 * 12) = Basic * 15 / 312
        $gratuityMinor = ($employee->gratuity_applicable && $basicEarned > 0)
            ? $this->roundHalfUpInt(bcdiv(bcmul((string) $basicEarned, '15', 6), '312', 6))
            : 0;
        if ($gratuityMinor > 0 && isset($payHeads['GRATUITY'])) {
            $lineItems[] = $this->formatLine($payHeads['GRATUITY'], $gratuityMinor);
        }

        $totalDeductions = $pfEe + $esicEe + $ptMinor + $tdsMinor + $otherDeductions;
        $netPay = max(0, $grossEarnings - $totalDeductions);

        return [
            'calendar_days' => $calendarDays,
            'payable_days' => $payableDaysStr,
            'gross_earnings_minor' => $grossEarnings,
            'pf_employee_minor' => $pfEe,
            'pf_employer_minor' => $pfEr,
            'esic_employee_minor' => $esicEe,
            'esic_employer_minor' => $esicEr,
            'professional_tax_minor' => $ptMinor,
            'tds_192_minor' => $tdsMinor,
            'gratuity_accrual_minor' => $gratuityMinor,
            'other_deductions_minor' => $otherDeductions,
            'other_deduction_accounts' => $otherDeductionAccountAmounts,
            'total_deductions_minor' => $totalDeductions,
            'net_pay_minor' => $netPay,
            'employer_stat_total_minor' => $pfEr + $esicEr + $gratuityMinor,
            'lines' => $lineItems,
        ];
    }

    public function computeProfessionalTaxMinor(int $grossEarnedMinor, string $payPeriod, string $stateCode = '27'): int
    {
        if ($grossEarnedMinor <= 750000) {
            return 0;
        }
        if ($grossEarnedMinor <= 1000000) {
            return 17500;
        }
        $month = substr($payPeriod, 5, 2);

        return ($month === '02') ? 30000 : 20000;
    }

    /**
     * Computes Indian Sec 192 Salary TDS under New Regime (FY 25-26/26-27 slabs + ₹75k std ded + Sec 87A ₹12L rebate + 4% Cess)
     * and Old Regime (₹50k std ded + Sec 80C EE PF up to ₹1.5L + Sec 87A ₹5L rebate + 4% Cess).
     */
    public function computeMonthlyTds192Minor(int $monthlyGrossMinor, int $monthlyPfEeMinor, string $regime = 'NEW'): int
    {
        if ($monthlyGrossMinor <= 0) {
            return 0;
        }

        $annualGross = $monthlyGrossMinor * 12;
        if (strtoupper($regime) === 'OLD') {
            $stdDed = 5000000;
            $sec80c = min(15000000, $monthlyPfEeMinor * 12);
            $taxable = max(0, $annualGross - $stdDed - $sec80c);
            if ($taxable <= 50000000) {
                return 0;
            }
            $slabs = [
                [0, 25000000, 0],
                [25000000, 50000000, 500],
                [50000000, 100000000, 2000],
                [100000000, PHP_INT_MAX, 3000],
            ];
        } else {
            $stdDed = 7500000;
            $taxable = max(0, $annualGross - $stdDed);
            if ($taxable <= 120000000) {
                return 0;
            }
            $slabs = [
                [0, 40000000, 0],
                [40000000, 80000000, 500],
                [80000000, 120000000, 1000],
                [120000000, 160000000, 1500],
                [160000000, 200000000, 2000],
                [200000000, 240000000, 2500],
                [240000000, PHP_INT_MAX, 3000],
            ];
        }

        $baseTax = 0;
        foreach ($slabs as [$low, $high, $rateBps]) {
            if ($taxable <= $low) {
                break;
            }
            $slice = min($taxable, $high) - $low;
            $baseTax += $this->roundHalfUpInt(bcdiv(bcmul((string) $slice, (string) $rateBps, 6), '10000', 6));
        }

        // Apply marginal relief check for New Regime slightly above ₹12,00,000
        if (strtoupper($regime) === 'NEW') {
            $excessOver12L = $taxable - 120000000;
            if ($baseTax > $excessOver12L) {
                $baseTax = $excessOver12L;
            }
        }

        $withCess = $baseTax + $this->roundHalfUpInt(bcdiv(bcmul((string) $baseTax, '400', 6), '10000', 6));

        return $this->roundHalfUpInt(bcdiv((string) $withCess, '12', 6));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatLine(PayHead $head, int $amountMinor): array
    {
        return [
            'pay_head_id' => $head->id,
            'head_code' => $head->code,
            'head_name' => $head->name,
            'head_type' => $head->head_type,
            'statutory_category' => $head->statutory_category,
            'amount_minor' => $amountMinor,
        ];
    }

    private function roundHalfUpInt(string $decimalString): int
    {
        $negative = str_starts_with($decimalString, '-');
        $absValue = ltrim($decimalString, '+-');
        if (! str_contains($absValue, '.')) {
            return $negative ? -(int) $absValue : (int) $absValue;
        }
        [$whole, $frac] = explode('.', $absValue, 2);
        $roundedAbs = $whole === '' ? '0' : $whole;
        if (isset($frac[0]) && (int) $frac[0] >= 5) {
            $roundedAbs = bcadd($roundedAbs, '1', 0);
        }
        $res = (int) $roundedAbs;

        return $negative ? -$res : $res;
    }
}
