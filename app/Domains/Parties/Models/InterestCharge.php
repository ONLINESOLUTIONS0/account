<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use Illuminate\Database\Eloquent\Model;

class InterestCharge extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'from_date' => 'date:Y-m-d',
            'to_date' => 'date:Y-m-d',
            'overdue_days' => 'integer',
            'principal_minor' => 'integer',
            'rate_bps' => 'integer',
            'interest_minor' => 'integer',
        ];
    }
}
