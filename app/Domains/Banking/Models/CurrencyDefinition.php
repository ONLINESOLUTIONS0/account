<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use Illuminate\Database\Eloquent\Model;

class CurrencyDefinition extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scale' => 'integer',
            'is_base' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
