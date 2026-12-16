<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Payroll\Services\PayrollStatutoryEngine;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function summary(int $companyId, PayrollRunService $payroll): JsonResponse
    {
        return response()->json(['data' => $payroll->getPayrollSummaryReport($companyId)]);
    }

    public function seedPayHeads(int $companyId, PayrollStatutoryEngine $engine): JsonResponse
    {
        return response()->json(['data' => array_values($engine->seedStandardPayHeads($companyId))], 201);
    }

    public function createEmployee(Request $request, int $companyId, PayrollRunService $payroll): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'employee_code' => ['required', 'string', 'max:48'],
            'full_name' => ['required', 'string', 'max:180'],
            'date_of_joining' => ['required', 'date_format:Y-m-d'],
            'designation' => ['nullable', 'string', 'max:100'],
            'department' => ['nullable', 'string', 'max:100'],
            'pan' => ['nullable', 'string', 'max:20'],
            'uan' => ['nullable', 'string', 'max:32'],
            'esic_ip_number' => ['nullable', 'string', 'max:32'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:48'],
            'ifsc_code' => ['nullable', 'string', 'max:20'],
            'tax_regime' => ['nullable', 'in:NEW,OLD'],
            'pf_applicable' => ['nullable', 'boolean'],
            'pf_wage_cap_restricted' => ['nullable', 'boolean'],
            'esic_applicable' => ['nullable', 'boolean'],
            'pt_applicable' => ['nullable', 'boolean'],
            'gratuity_applicable' => ['nullable', 'boolean'],
            'cost_centre_id' => ['nullable', 'integer'],
        ]);

        try {
            return response()->json([
                'data' => $payroll->createEmployee(
                    $companyId,
                    (int) $data['branch_id'],
                    $data['employee_code'],
                    $data['full_name'],
                    $data['date_of_joining'],
                    $data['designation'] ?? null,
                    $data['department'] ?? null,
                    $data['pan'] ?? null,
                    $data['uan'] ?? null,
                    $data['esic_ip_number'] ?? null,
                    $data['bank_name'] ?? null,
                    $data['bank_account_no'] ?? null,
                    $data['ifsc_code'] ?? null,
                    $data['tax_regime'] ?? 'NEW',
                    (bool) ($data['pf_applicable'] ?? true),
                    (bool) ($data['pf_wage_cap_restricted'] ?? true),
                    (bool) ($data['esic_applicable'] ?? true),
                    (bool) ($data['pt_applicable'] ?? true),
                    (bool) ($data['gratuity_applicable'] ?? true),
                    isset($data['cost_centre_id']) ? (int) $data['cost_centre_id'] : null,
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function assignStructure(Request $request, int $companyId, int $employeeId, PayrollRunService $payroll): JsonResponse
    {
        $data = $request->validate([
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'components' => ['required', 'array', 'min:1'],
            'components.*.head_code' => ['required', 'string'],
            'components.*.monthly_amount_minor' => ['nullable', 'integer', 'min:0'],
            'components.*.percentage_bps' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            return response()->json([
                'data' => $payroll->assignSalaryStructure($companyId, $employeeId, $data['effective_from'], $data['components']),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function recordAttendance(Request $request, int $companyId, PayrollRunService $payroll): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'employee_id' => ['required', 'integer'],
            'pay_period' => ['required', 'string', 'size:7'],
            'calendar_days' => ['required', 'integer', 'min:1', 'max:31'],
            'days_worked' => ['required', 'numeric', 'min:0'],
            'lop_days' => ['nullable', 'numeric', 'min:0'],
            'paid_leave_days' => ['nullable', 'numeric', 'min:0'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0'],
            'overtime_rate_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        try {
            return response()->json([
                'data' => $payroll->recordAttendance(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    (int) $data['employee_id'],
                    $data['pay_period'],
                    (int) $data['calendar_days'],
                    $data['days_worked'],
                    $data['lop_days'] ?? 0,
                    $data['paid_leave_days'] ?? 0,
                    $data['overtime_hours'] ?? 0,
                    (int) ($data['overtime_rate_minor'] ?? 0),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function runPayroll(Request $request, int $companyId, PayrollRunService $payroll): JsonResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['required', 'integer'],
            'pay_period' => ['required', 'string', 'size:7'],
            'run_date' => ['required', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer'],
            'post_journal' => ['nullable', 'boolean'],
        ]);

        try {
            return response()->json([
                'data' => $payroll->runMonthlyPayroll(
                    $companyId,
                    (int) $data['financial_year_id'],
                    $data['pay_period'],
                    $data['run_date'],
                    isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                    (bool) ($data['post_journal'] ?? true),
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function paySalaries(Request $request, int $companyId, int $runId, PayrollRunService $payroll): JsonResponse
    {
        $data = $request->validate([
            'bank_ledger_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            return response()->json([
                'data' => $payroll->paySalariesViaBank(
                    $companyId,
                    $runId,
                    (int) $data['bank_ledger_account_id'],
                    $data['payment_date'],
                    $data['reference_no'] ?? null,
                    $this->actorEmail($request),
                ),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function remitStatutory(Request $request, int $companyId, PayrollRunService $payroll): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'statutory_type' => ['required', 'in:PF,EPF,ESIC,PT,TDS_192'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'bank_ledger_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'challan_ref' => ['required', 'string', 'max:100'],
        ]);

        try {
            return response()->json([
                'data' => $payroll->remitStatutoryDues(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    $data['statutory_type'],
                    (int) $data['amount_minor'],
                    (int) $data['bank_ledger_account_id'],
                    $data['payment_date'],
                    $data['challan_ref'],
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
