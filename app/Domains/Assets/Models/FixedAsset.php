<?php

declare(strict_types=1);

namespace App\Domains\Assets\Models;

use App\Domains\Accounting\Models\CostCentre;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Organization\Models\Branch;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAsset extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date:Y-m-d',
            'put_to_use_date' => 'date:Y-m-d',
            'disposal_date' => 'date:Y-m-d',
            'gross_cost_minor' => 'integer',
            'salvage_value_minor' => 'integer',
            'accumulated_dep_book_minor' => 'integer',
            'impairment_loss_minor' => 'integer',
            'net_book_value_minor' => 'integer',
            'it_act_opening_wdv_minor' => 'integer',
            'it_act_accumulated_dep_minor' => 'integer',
            'useful_life_months' => 'integer',
            'book_rate_bps' => 'integer',
            'it_act_rate_bps' => 'integer',
            'disposal_proceeds_minor' => 'integer',
            'disposal_gain_loss_minor' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(FixedAssetCategory::class, 'category_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'branch_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class, 'cost_centre_id');
    }

    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(CommercialDocument::class, 'source_document_id');
    }

    public function vendorParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'vendor_party_id');
    }

    public function capitalizationVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'capitalization_voucher_id');
    }

    public function disposalVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'disposal_voucher_id');
    }

    public function depreciationEntries(): HasMany
    {
        return $this->hasMany(FixedAssetDepreciationEntry::class, 'asset_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FixedAssetMovement::class, 'asset_id');
    }
}
