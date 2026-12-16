<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class TdsEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'deduction_date' => 'date:Y-m-d',
            'gross_amount_minor' => 'integer',
            'applied_rate_bps' => 'integer',
            'tax_minor' => 'integer',
        ];
    }
}
