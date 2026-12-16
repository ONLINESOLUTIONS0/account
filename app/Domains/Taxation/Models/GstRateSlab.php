<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class GstRateSlab extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'gst_rate_bps' => 'integer',
            'cess_bps' => 'integer',
            'effective_from' => 'date:Y-m-d',
            'effective_to' => 'date:Y-m-d',
            'is_exempt' => 'boolean',
            'is_nil_rated' => 'boolean',
        ];
    }
}
