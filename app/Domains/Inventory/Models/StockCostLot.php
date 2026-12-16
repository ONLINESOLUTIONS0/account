<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockCostLot extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date:Y-m-d',
            'unit_cost_minor' => 'integer',
            'is_exhausted' => 'boolean',
        ];
    }
}
