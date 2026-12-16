<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;

class RbacRole extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'permissions_json' => 'array',
            'max_approval_amount_minor' => 'integer',
            'is_system' => 'boolean',
        ];
    }
}
