<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Accounting\Models\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAssetCategory extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'default_book_useful_life_months' => 'integer',
            'default_residual_pct_bps' => 'integer',
            'default_book_rate_bps' => 'integer',
            'default_it_act_rate_bps' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }

    public function accumDepAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accum_dep_account_id');
    }

    public function depExpenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'dep_expense_account_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(FixedAsset::class, 'category_id');
    }
}
