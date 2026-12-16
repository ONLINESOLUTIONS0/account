<?php

declare(strict_types=1);

namespace App\Domains\Governance\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalRule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'min_amount_minor' => 'integer',
            'require_checker_diff_from_maker' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
