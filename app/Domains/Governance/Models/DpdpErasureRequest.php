<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;

class DpdpErasureRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'erased_fields_json' => 'array',
            'executed_at' => 'datetime',
        ];
    }
}
