<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class BomComponent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scrap_pct_bps' => 'integer',
            'is_byproduct' => 'boolean',
            'byproduct_credit_minor' => 'integer',
        ];
    }
}
