<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'next_run_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'last_run_at' => 'datetime',
            'auto_post' => 'boolean',
            'payload_json' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
