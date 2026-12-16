<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use App\Domains\Accounting\Models\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayHead extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'default_rate_bps' => 'integer',
            'is_taxable_income' => 'boolean',
            'affects_pf_wage' => 'boolean',
            'affects_esic_wage' => 'boolean',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'ledger_account_id');
    }
}
