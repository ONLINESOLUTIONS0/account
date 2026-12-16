<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobWorkOrder extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'challan_date' => 'date:Y-m-d',
            'expected_return_date' => 'date:Y-m-d',
            'labor_charge_minor' => 'integer',
        ];
    }

    public function materials(): HasMany
    {
        return $this->hasMany(JobWorkMaterial::class);
    }
}
