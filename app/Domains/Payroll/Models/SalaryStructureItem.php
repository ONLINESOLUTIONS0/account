<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryStructureItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'monthly_amount_minor' => 'integer',
            'percentage_bps' => 'integer',
            'effective_from' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function payHead(): BelongsTo
    {
        return $this->belongsTo(PayHead::class, 'pay_head_id');
    }
}
