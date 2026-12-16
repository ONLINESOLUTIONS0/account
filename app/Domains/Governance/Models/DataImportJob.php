<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;

class DataImportJob extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'created_count' => 'integer',
            'updated_count' => 'integer',
            'skipped_count' => 'integer',
            'summary_json' => 'array',
        ];
    }
}
