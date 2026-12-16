<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class RouteVisit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visit_date' => 'date:Y-m-d',
            'order_amount_minor' => 'integer',
            'collection_minor' => 'integer',
        ];
    }
}
