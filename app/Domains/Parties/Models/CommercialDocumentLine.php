<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use Illuminate\Database\Eloquent\Model;

class CommercialDocumentLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'unit_price_minor' => 'integer',
            'discount_bps' => 'integer',
            'discount_minor' => 'integer',
            'taxable_minor' => 'integer',
            'gst_rate_bps' => 'integer',
            'cgst_minor' => 'integer',
            'sgst_minor' => 'integer',
            'igst_minor' => 'integer',
            'cess_minor' => 'integer',
            'line_total_minor' => 'integer',
        ];
    }
}
