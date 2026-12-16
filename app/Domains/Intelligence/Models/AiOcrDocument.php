<?php

declare(strict_types=1);

namespace App\Domains\Intelligence\Models;

use Illuminate\Database\Eloquent\Model;

class AiOcrDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date:Y-m-d',
            'detected_total_minor' => 'integer',
            'confidence_pct' => 'integer',
            'extracted_json' => 'array',
        ];
    }
}
