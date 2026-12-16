<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use App\Domains\Accounting\Models\LedgerEntry;
use App\Domains\Accounting\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'txn_date' => 'date:Y-m-d',
            'value_date' => 'date:Y-m-d',
            'amount_minor' => 'integer',
            'running_balance_minor' => 'integer',
            'match_confidence' => 'integer',
            'reconciled_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(BankStatementBatch::class, 'batch_id');
    }

    public function matchedVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'matched_voucher_id');
    }

    public function matchedLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(LedgerEntry::class, 'matched_ledger_entry_id');
    }
}
