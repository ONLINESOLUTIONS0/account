<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Models;

use Illuminate\Database\Eloquent\Model;

class ImsInvoiceAction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date:Y-m-d',
            'cutoff_date' => 'date:Y-m-d',
            'taxable_minor' => 'integer',
            'tax_minor' => 'integer',
            'acted_at' => 'datetime',
        ];
    }
}
