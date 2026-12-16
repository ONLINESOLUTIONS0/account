<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bom extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'overhead_cost_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function finishedItem(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'finished_item_id');
    }

    public function components(): HasMany
    {
        return $this->hasMany(BomComponent::class);
    }
}
