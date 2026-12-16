<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class TdsLowerCertificate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'approved_rate_bps' => 'integer',
            'valid_from' => 'date:Y-m-d',
            'valid_to' => 'date:Y-m-d',
            'limit_minor' => 'integer',
        ];
    }
}
