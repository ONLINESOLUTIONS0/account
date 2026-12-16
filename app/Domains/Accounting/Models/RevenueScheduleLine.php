<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Models;

use Illuminate\Database\Eloquent\Model;

class RevenueScheduleLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_no' => 'integer',
            'recognition_date' => 'date:Y-m-d',
            'amount_minor' => 'integer',
        ];
    }
}
