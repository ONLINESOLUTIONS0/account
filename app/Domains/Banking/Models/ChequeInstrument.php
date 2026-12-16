<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use App\Domains\Accounting\Models\Voucher;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChequeInstrument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cheque_date' => 'date:Y-m-d',
            'issue_or_receive_date' => 'date:Y-m-d',
            'cleared_date' => 'date:Y-m-d',
            'bounced_date' => 'date:Y-m-d',
            'amount_minor' => 'integer',
            'bounce_charges_minor' => 'integer',
            'is_pdc' => 'boolean',
            'is_crossed_ac_payee' => 'boolean',
            'print_count' => 'integer',
            'last_printed_at' => 'datetime',
            'print_payload_json' => 'array',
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

    public function clearingVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'clearing_voucher_id');
    }
}
