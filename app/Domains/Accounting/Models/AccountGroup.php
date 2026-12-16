<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountGroup extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'affects_gross_profit' => 'boolean',
            'display_order' => 'integer',
            'is_system' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_group_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_group_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'group_id');
    }
}
