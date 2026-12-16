<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class EwayBill extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ewb_date' => 'datetime',
            'valid_until' => 'datetime',
            'distance_km' => 'integer',
            'ewb_payload_json' => 'array',
        ];
    }
}
