<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Models;

use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Organization\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'date_of_joining' => 'date:Y-m-d',
            'date_of_exit' => 'date:Y-m-d',
            'pf_applicable' => 'boolean',
            'pf_wage_cap_restricted' => 'boolean',
            'esic_applicable' => 'boolean',
            'pt_applicable' => 'boolean',
            'gratuity_applicable' => 'boolean',
            'annual_ctc_minor' => 'integer',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class, 'cost_centre_id');
    }

    public function structureItems(): HasMany
    {
        return $this->hasMany(SalaryStructureItem::class, 'employee_id');
    }
}
