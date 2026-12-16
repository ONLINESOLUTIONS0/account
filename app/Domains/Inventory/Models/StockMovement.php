<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date:Y-m-d',
            'unit_cost_minor' => 'integer',
            'total_cost_minor' => 'integer',
        ];
    }
}
