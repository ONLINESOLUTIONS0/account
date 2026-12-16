<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class SchemeClaim extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'claim_date' => 'date:Y-m-d',
            'claim_amount_minor' => 'integer',
        ];
    }
}
