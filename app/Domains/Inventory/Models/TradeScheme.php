<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class TradeScheme extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'discount_bps' => 'integer',
            'valid_from' => 'date:Y-m-d',
            'valid_to' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }
}
