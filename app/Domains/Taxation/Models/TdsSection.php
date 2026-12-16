<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Models;

use Illuminate\Database\Eloquent\Model;

class TdsSection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate_individual_bps' => 'integer',
            'rate_company_bps' => 'integer',
            'rate_no_pan_bps' => 'integer',
            'single_txn_threshold_minor' => 'integer',
            'annual_threshold_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
