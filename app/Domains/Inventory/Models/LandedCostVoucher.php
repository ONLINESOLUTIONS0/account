<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandedCostVoucher extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cost_date' => 'date:Y-m-d',
            'total_charge_minor' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(LandedCostItem::class, 'landed_cost_voucher_id');
    }
}
