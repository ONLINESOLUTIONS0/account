<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookEndpoint extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'events_json' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
