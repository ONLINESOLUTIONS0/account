<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankStatementBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'statement_from' => 'date:Y-m-d',
            'statement_to' => 'date:Y-m-d',
            'total_lines' => 'integer',
            'matched_lines' => 'integer',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }

    public function mapper(): BelongsTo
    {
        return $this->belongsTo(BankStatementMapper::class, 'mapper_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class, 'batch_id');
    }
}
