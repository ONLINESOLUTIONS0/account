<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FixedAssetMovement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'movement_date' => 'date:Y-m-d',
            'amount_minor' => 'integer',
            'gain_loss_minor' => 'integer',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'asset_id');
    }
}
