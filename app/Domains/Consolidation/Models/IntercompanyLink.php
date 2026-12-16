<?php

declare(strict_types=1);

namespace App\Domains\Consolidation\Models;

use Illuminate\Database\Eloquent\Model;

class IntercompanyLink extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'txn_date' => 'date:Y-m-d',
        ];
    }
}
