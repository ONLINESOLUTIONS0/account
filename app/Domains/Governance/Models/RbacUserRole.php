<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RbacUserRole extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'allowed_branch_ids_json' => 'array',
            'allowed_voucher_types_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(RbacRole::class, 'role_id');
    }
}
