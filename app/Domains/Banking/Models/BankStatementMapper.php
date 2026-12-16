<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use Illuminate\Database\Eloquent\Model;

class BankStatementMapper extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'skip_rows' => 'integer',
            'extra_config_json' => 'array',
        ];
    }
}
