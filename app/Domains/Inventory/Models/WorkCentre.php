<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class WorkCentre extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hourly_cost_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
