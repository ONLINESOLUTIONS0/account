<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use App\Domains\Accounting\Models\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Party extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'credit_limit_minor' => 'integer',
            'credit_days' => 'integer',
            'interest_rate_bps' => 'integer',
            'grace_days' => 'integer',
            'is_msme' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(PartyAddress::class);
    }
}
