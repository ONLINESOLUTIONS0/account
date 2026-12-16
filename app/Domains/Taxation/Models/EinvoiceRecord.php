<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class EinvoiceRecord extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'ack_date' => 'datetime',
            'cancelled_at' => 'datetime',
            'nic_payload_json' => 'array',
        ];
    }
}
