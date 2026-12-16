<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use App\Domains\Accounting\Models\Voucher;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UpiPaymentRequest extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'document_id');
    }

    public function receiptVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'receipt_voucher_id');
    }
}
