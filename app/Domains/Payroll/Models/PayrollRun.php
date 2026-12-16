<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use App\Domains\Accounting\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'run_date' => 'date:Y-m-d',
            'employee_count' => 'integer',
            'total_gross_minor' => 'integer',
            'total_ee_deductions_minor' => 'integer',
            'total_employer_stat_minor' => 'integer',
            'total_net_pay_minor' => 'integer',
        ];
    }

    public function salaryJournalVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'salary_journal_voucher_id');
    }

    public function payoutVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'payout_voucher_id');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class, 'payroll_run_id');
    }
}
