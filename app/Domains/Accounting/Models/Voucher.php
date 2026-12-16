<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Voucher extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'voucher_date' => 'date:Y-m-d',
            'is_non_posting' => 'boolean',
            'version' => 'integer',
            'posted_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->orderBy('line_no');
    }
}
