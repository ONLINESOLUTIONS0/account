<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'gst_rate_bps' => 'integer',
            'track_batches' => 'boolean',
            'track_expiry' => 'boolean',
            'track_serials' => 'boolean',
            'allow_negative_stock' => 'boolean',
            'standard_cost_minor' => 'integer',
            'selling_price_minor' => 'integer',
            'mrp_minor' => 'integer',
            'attributes_json' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function bundleComponents(): HasMany
    {
        return $this->hasMany(ItemBundleComponent::class, 'bundle_item_id');
    }
}
