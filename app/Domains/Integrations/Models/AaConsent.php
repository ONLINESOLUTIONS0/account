<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

class AaConsent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_range_from' => 'date:Y-m-d',
            'date_range_to' => 'date:Y-m-d',
            'last_fetched_at' => 'datetime',
        ];
    }
}
