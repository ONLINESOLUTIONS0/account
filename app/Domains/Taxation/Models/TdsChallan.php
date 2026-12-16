<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class TdsChallan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date:Y-m-d',
            'tax_amount_minor' => 'integer',
            'interest_minor' => 'integer',
            'total_paid_minor' => 'integer',
        ];
    }
}
