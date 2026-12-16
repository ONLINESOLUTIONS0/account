<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use Illuminate\Database\Eloquent\Model;

class PartyAddress extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_default_billing' => 'boolean',
            'is_default_shipping' => 'boolean',
        ];
    }
}
