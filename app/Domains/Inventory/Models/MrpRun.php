<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class MrpRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'run_date' => 'date:Y-m-d',
            'demand_json' => 'array',
            'net_requirements_json' => 'array',
        ];
    }
}
