<?php

declare(strict_types=1);

namespace App\Domains\Organization\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'currency_scale' => 'integer',
            'is_active' => 'boolean',
            'pos_settings_json' => 'array',
        ];
    }

    public function resolvedBusinessCategory(): string
    {
        return \App\Domains\Organization\Support\BusinessCategories::normalizeCategory($this->business_category);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvedPosSettings(): array
    {
        return \App\Domains\Organization\Support\BusinessCategories::normalizeSettings(
            is_array($this->pos_settings_json) ? $this->pos_settings_json : []
        );
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function financialYears(): HasMany
    {
        return $this->hasMany(FinancialYear::class);
    }
}
