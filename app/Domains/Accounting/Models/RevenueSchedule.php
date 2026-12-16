<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RevenueSchedule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'total_amount_minor' => 'integer',
            'periods_count' => 'integer',
            'start_date' => 'date:Y-m-d',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RevenueScheduleLine::class, 'revenue_schedule_id')->orderBy('period_no');
    }
}
