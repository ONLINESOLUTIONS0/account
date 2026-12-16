<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payslip extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'calendar_days' => 'integer',
            'gross_earnings_minor' => 'integer',
            'pf_employee_minor' => 'integer',
            'pf_employer_minor' => 'integer',
            'esic_employee_minor' => 'integer',
            'esic_employer_minor' => 'integer',
            'professional_tax_minor' => 'integer',
            'tds_192_minor' => 'integer',
            'gratuity_accrual_minor' => 'integer',
            'other_deductions_minor' => 'integer',
            'total_deductions_minor' => 'integer',
            'net_pay_minor' => 'integer',
            'payslip_payload_json' => 'array',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class, 'payslip_id');
    }
}
