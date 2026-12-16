<?php

declare(strict_types=1);

namespace App\Domains\Parties\Models;

use App\Domains\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CommercialDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'doc_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'acceptance_date' => 'date:Y-m-d',
            'is_reverse_charge' => 'boolean',
            'is_tax_inclusive' => 'boolean',
            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'taxable_minor' => 'integer',
            'cgst_minor' => 'integer',
            'sgst_minor' => 'integer',
            'igst_minor' => 'integer',
            'cess_minor' => 'integer',
            'round_off_minor' => 'integer',
            'grand_total_minor' => 'integer',
            'settled_minor' => 'integer',
        ];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CommercialDocumentLine::class, 'document_id')->orderBy('line_no');
    }
}
