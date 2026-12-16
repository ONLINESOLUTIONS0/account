<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class JobWorkMaterial extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_cost_minor' => 'integer'];
    }
}
