<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ItemBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'mfg_date' => 'date:Y-m-d',
            'expiry_date' => 'date:Y-m-d',
        ];
    }
}
