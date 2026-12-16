<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use Illuminate\Database\Eloquent\Model;

class FxRate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_date' => 'date:Y-m-d',
        ];
    }
}
