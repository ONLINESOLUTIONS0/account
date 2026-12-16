<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

class DpiSyncLog extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'request_json' => 'array',
            'response_json' => 'array',
        ];
    }
}
