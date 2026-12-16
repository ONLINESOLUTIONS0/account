<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartyPortalToken extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'can_accept_quotes' => 'boolean',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
