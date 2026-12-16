<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Accounting\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedAssetDepreciationEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'days_used' => 'integer',
            'opening_carrying_minor' => 'integer',
            'depreciation_minor' => 'integer',
            'closing_carrying_minor' => 'integer',
            'is_half_rate_applied' => 'boolean',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'asset_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'voucher_id');
    }
}
