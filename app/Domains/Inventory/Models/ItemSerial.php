<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ItemSerial extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['unit_cost_minor' => 'integer'];
    }
}
