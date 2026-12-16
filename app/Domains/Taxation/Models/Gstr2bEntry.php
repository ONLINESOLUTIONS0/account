<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class Gstr2bEntry extends Model
{
    protected $table = 'gstr2b_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date:Y-m-d',
            'invoice_value_minor' => 'integer',
            'taxable_minor' => 'integer',
            'igst_minor' => 'integer',
            'cgst_minor' => 'integer',
            'sgst_minor' => 'integer',
            'cess_minor' => 'integer',
            'is_reverse_charge' => 'boolean',
            'itc_eligible' => 'boolean',
        ];
    }
}
