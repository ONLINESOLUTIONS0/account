<?php

declare(strict_types=1);

namespace App\Domains\Banking\Models;

use Illuminate\Database\Eloquent\Model;

class FxTransaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'foreign_amount_minor' => 'integer',
            'booked_base_minor' => 'integer',
            'settled_or_revalued_base_minor' => 'integer',
            'fx_gain_loss_minor' => 'integer',
            'event_date' => 'date:Y-m-d',
        ];
    }
}
