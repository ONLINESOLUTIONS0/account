<?php

declare(strict_types=1);

namespace App\Domains\Consolidation\Models;

use App\Domains\Organization\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyGroupMember extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ownership_bps' => 'integer'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }
}
