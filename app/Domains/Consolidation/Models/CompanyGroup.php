<?php

declare(strict_types=1);

namespace App\Domains\Consolidation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanyGroup extends Model
{
    protected $guarded = ['id'];

    public function members(): HasMany
    {
        return $this->hasMany(CompanyGroupMember::class, 'company_group_id');
    }
}
