<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class LandedCostItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'allocated_charge_minor' => 'integer',
            'old_unit_cost_minor' => 'integer',
            'new_unit_cost_minor' => 'integer',
        ];
    }
}
