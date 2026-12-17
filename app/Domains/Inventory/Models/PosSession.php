<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class PosSession extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'opening_cash_minor' => 'integer',
            'cash_sales_minor' => 'integer',
            'upi_sales_minor' => 'integer',
            'card_sales_minor' => 'integer',
            'cash_in_minor' => 'integer',
            'cash_out_minor' => 'integer',
            'expected_cash_minor' => 'integer',
            'counted_cash_minor' => 'integer',
            'cash_variance_minor' => 'integer',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }
}
