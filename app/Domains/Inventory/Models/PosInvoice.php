<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosInvoice extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'bill_date' => 'date:Y-m-d',
            'discount_minor' => 'integer',
            'taxable_minor' => 'integer',
            'cgst_minor' => 'integer',
            'sgst_minor' => 'integer',
            'grand_total_minor' => 'integer',
            'returned_at' => 'datetime',
            'payments_json' => 'array',
            'thermal_payload_json' => 'array',
        ];
    }

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class, 'pos_session_id');
    }
}
