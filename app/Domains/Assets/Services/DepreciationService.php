<?php

declare(strict_types=1);

namespace App\Domains\Assets\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Assets\Models\FixedAsset;
use App\Domains\Assets\Models\FixedAssetCategory;
use App\Domains\Assets\Models\FixedAssetDepreciationEntry;
use App\Domains\Assets\Models\FixedAssetMovement;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\FinancialYear;
use Illuminate\Support\Facades\DB;

/**
 * Computes Companies Act Schedule II (SLM & WDV pro-rata daily) and Income Tax Act Section 32
 * (Block WDV + <180-day 50% Half-Rate Rule) depreciation schedules with atomic GL posting.
 */
final class DepreciationService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * Run Books Act (SLM / WDV) depreciation for a monthly or annual period and optionally post one grouped JOURNAL voucher.
     */
    public function runBooksDepreciationSchedule(
        int $companyId,
        int $financialYearId,
        string $periodStart,
        string $periodEnd,
        bool $postJournal = true,
        ?int $branchId = null,
        string $actor = 'system',
    ): array {
        if ($periodEnd < $periodStart) {
            throw new AccountingValidationException('period_end must be >= period_start.');
        }

        return DB::transaction(function () use ($companyId, $financialYearId, $periodStart, $periodEnd, $postJournal, $branchId, $actor): array {
            $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            $fyStart = $fy->start_date->format('Y-m-d');
            $fyEnd = $fy->end_date->format('Y-m-d');
            if ($periodStart < $fyStart || $periodEnd > $fyEnd) {
                throw new AccountingValidationException("Depreciation period {$periodStart}..{$periodEnd} falls outside FY {$fy->code}.");
            }

            $fyDays = $this->inclusiveDays($fyStart, $fyEnd);

            $query = FixedAsset::query()
                ->where('company_id', $companyId)
                ->where('status', 'ACTIVE')
                ->where('put_to_use_date', '<=', $periodEnd)
                ->with('category')
                ->orderBy('id');
            if ($branchId !== null) {
                $query->where('branch_id', $branchId);
            }

            $assets = $query->lockForUpdate()->get();

            $computed = [];
            $drGroups = [];
            $crGroups = [];
            $totalDepMinor = 0;
            $postingBranchId = $branchId;

            foreach ($assets as $asset) {
                $already = FixedAssetDepreciationEntry::query()
                    ->where('asset_id', $asset->id)
                    ->where('regime', 'BOOKS_ACT')
                    ->where('period_start', $periodStart)
                    ->where('period_end', $periodEnd)
                    ->exists();
                if ($already) {
                    continue;
                }

                $headroom = max(0, $asset->net_book_value_minor - $asset->salvage_value_minor);
                if ($headroom <= 0) {
                    continue;
                }

                $putToUse = $asset->put_to_use_date->format('Y-m-d');
                $effectiveStart = max($periodStart, $putToUse);
                $daysUsed = $this->inclusiveDays($effectiveStart, $periodEnd);
                if ($daysUsed <= 0) {
                    continue;
                }

                $depMinor = $asset->book_method === 'SLM'
                    ? $this->computeSlmMinor($asset, $daysUsed, $fyDays)
                    : $this->computeWdvBooksMinor($asset, $daysUsed, $fyDays);

                $depMinor = min($headroom, max(0, $depMinor));
                if ($depMinor <= 0) {
                    continue;
                }

                $postingBranchId ??= $asset->branch_id;
                $totalDepMinor += $depMinor;

                $drKey = $asset->category->dep_expense_account_id.'|'.($asset->cost_centre_id ?? 0);
                $drGroups[$drKey] = ($drGroups[$drKey] ?? 0) + $depMinor;

                $crKey = (string) $asset->category->accum_dep_account_id;
                $crGroups[$crKey] = ($crGroups[$crKey] ?? 0) + $depMinor;

                $computed[] = [
                    'asset' => $asset,
                    'days_used' => $daysUsed,
                    'opening_nbv' => $asset->net_book_value_minor,
                    'dep_minor' => $depMinor,
                    'closing_nbv' => $asset->net_book_value_minor - $depMinor,
                ];
            }

            $voucher = null;
            if ($postJournal && $totalDepMinor > 0 && $postingBranchId !== null) {
                $vLines = [];
                foreach ($drGroups as $key => $amt) {
                    [$accIdStr, $ccStr] = explode('|', $key);
                    $ccId = (int) $ccStr;
                    $vLines[] = new VoucherLineData(
                        accountId: (int) $accIdStr,
                        entryType: 'DR',
                        amountMinor: $amt,
                        costCentreId: $ccId > 0 ? $ccId : null,
                        lineNarration: "Depreciation Expense ({$periodStart}..{$periodEnd})",
                    );
                }
                foreach ($crGroups as $accIdStr => $amt) {
                    $vLines[] = new VoucherLineData(
                        accountId: (int) $accIdStr,
                        entryType: 'CR',
                        amountMinor: $amt,
                        lineNarration: "Accumulated Depreciation ({$periodStart}..{$periodEnd})",
                    );
                }

                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $postingBranchId,
                    financialYearId: $financialYearId,
                    voucherType: 'JOURNAL',
                    voucherDate: $periodEnd,
                    lines: $vLines,
                    narration: "Automated Depreciation Run ({$periodStart} to {$periodEnd})",
                    referenceNo: "DEP-{$periodEnd}",
                    postImmediately: true,
                    actor: $actor,
                );
            }

            $entries = [];
            foreach ($computed as $row) {
                /** @var FixedAsset $asset */
                $asset = $row['asset'];
                $entry = FixedAssetDepreciationEntry::query()->create([
                    'company_id' => $companyId,
                    'branch_id' => $asset->branch_id,
                    'financial_year_id' => $financialYearId,
                    'asset_id' => $asset->id,
                    'regime' => 'BOOKS_ACT',
                    'method' => $asset->book_method,
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'days_used' => $row['days_used'],
                    'opening_carrying_minor' => $row['opening_nbv'],
                    'depreciation_minor' => $row['dep_minor'],
                    'closing_carrying_minor' => $row['closing_nbv'],
                    'is_half_rate_applied' => false,
                    'voucher_id' => $voucher?->id,
                    'actor' => $actor,
                ]);
                $entries[] = $entry;

                if ($postJournal) {
                    $asset->accumulated_dep_book_minor += $row['dep_minor'];
                    $asset->net_book_value_minor = $row['closing_nbv'];
                    if ($asset->net_book_value_minor <= $asset->salvage_value_minor) {
                        $asset->status = 'FULLY_DEPRECIATED';
                    }
                    $asset->save();
                }
            }

            if ($voucher !== null) {
                $this->auditLog->append($companyId, 'DEPRECIATION_RUN', $voucher->id, 'POST', $actor, after: [
                    'period' => "{$periodStart}..{$periodEnd}",
                    'assets_count' => count($entries),
                    'total_depreciation_minor' => $totalDepMinor,
                ]);
            }

            return [
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'assets_depreciated_count' => count($entries),
                'total_depreciation_minor' => $totalDepMinor,
                'voucher_id' => $voucher?->id,
                'voucher_no' => $voucher?->voucher_no,
                'entries' => $entries,
            ];
        });
    }

    /**
     * Income Tax Act 1961 Section 32 Block-Wise WDV Depreciation Schedule (enforcing 180-Day 50% Half-Rate Rule).
     */
    public function runIncomeTaxDepreciationSchedule(
        int $companyId,
        int $financialYearId,
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use ($companyId, $financialYearId, $actor): array {
            $fy = FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            $fyStart = $fy->start_date->format('Y-m-d');
            $fyEnd = $fy->end_date->format('Y-m-d');

            $assets = FixedAsset::query()
                ->where('company_id', $companyId)
                ->whereIn('status', ['ACTIVE', 'FULLY_DEPRECIATED'])
                ->where('put_to_use_date', '<=', $fyEnd)
                ->lockForUpdate()
                ->orderBy('id')
                ->get();

            $blocks = [];
            $totalTaxDep = 0;
            $entries = [];

            foreach ($assets as $asset) {
                $openingWdv = max(0, $asset->it_act_opening_wdv_minor - $asset->it_act_accumulated_dep_minor);
                if ($openingWdv <= 0) {
                    continue;
                }

                $putToUse = $asset->put_to_use_date->format('Y-m-d');
                $daysUsed = $this->inclusiveDays(max($fyStart, $putToUse), $fyEnd);
                $acquiredInCurrentFy = $putToUse >= $fyStart;
                $isHalfRate = $acquiredInCurrentFy && $daysUsed < 180;

                $existing = FixedAssetDepreciationEntry::query()
                    ->where('asset_id', $asset->id)
                    ->where('regime', 'IT_ACT')
                    ->where('period_start', $fyStart)
                    ->where('period_end', $fyEnd)
                    ->first();

                if ($existing) {
                    $depMinor = $existing->depreciation_minor;
                    $closingWdv = $existing->closing_carrying_minor;
                    $isHalfRate = $existing->is_half_rate_applied;
                    $openingWdv = $existing->opening_carrying_minor;
                } else {
                    $effectiveRateBps = $isHalfRate ? intdiv($asset->it_act_rate_bps, 2) : $asset->it_act_rate_bps;
                    $depMinor = $this->roundHalfUpInt(
                        bcdiv(bcmul((string) $openingWdv, (string) $effectiveRateBps, 6), '10000', 6)
                    );
                    $depMinor = min($openingWdv, max(0, $depMinor));
                    $closingWdv = $openingWdv - $depMinor;

                    $existing = FixedAssetDepreciationEntry::query()->create([
                        'company_id' => $companyId,
                        'branch_id' => $asset->branch_id,
                        'financial_year_id' => $financialYearId,
                        'asset_id' => $asset->id,
                        'regime' => 'IT_ACT',
                        'method' => 'WDV',
                        'period_start' => $fyStart,
                        'period_end' => $fyEnd,
                        'days_used' => $daysUsed,
                        'opening_carrying_minor' => $openingWdv,
                        'depreciation_minor' => $depMinor,
                        'closing_carrying_minor' => $closingWdv,
                        'is_half_rate_applied' => $isHalfRate,
                        'voucher_id' => null,
                        'actor' => $actor,
                    ]);
                    $asset->it_act_accumulated_dep_minor += $depMinor;
                    $asset->save();
                }

                $entries[] = $existing;
                $totalTaxDep += $depMinor;

                $blockName = $asset->it_act_block_name ?: "Block ({$asset->it_act_rate_bps} bps)";
                if (! isset($blocks[$blockName])) {
                    $blocks[$blockName] = [
                        'block_name' => $blockName,
                        'rate_pct' => $asset->it_act_rate_bps / 100,
                        'opening_or_additions_minor' => 0,
                        'half_rate_additions_minor' => 0,
                        'full_rate_base_minor' => 0,
                        'tax_depreciation_minor' => 0,
                        'closing_wdv_minor' => 0,
                    ];
                }
                $blocks[$blockName]['opening_or_additions_minor'] += $openingWdv;
                if ($isHalfRate) {
                    $blocks[$blockName]['half_rate_additions_minor'] += $openingWdv;
                } else {
                    $blocks[$blockName]['full_rate_base_minor'] += $openingWdv;
                }
                $blocks[$blockName]['tax_depreciation_minor'] += $depMinor;
                $blocks[$blockName]['closing_wdv_minor'] += $closingWdv;
            }

            return [
                'financial_year_id' => $financialYearId,
                'fy_code' => $fy->code,
                'total_it_act_depreciation_minor' => $totalTaxDep,
                'blocks' => array_values($blocks),
                'entries' => $entries,
            ];
        });
    }

    public function getAssetRegisterReport(int $companyId, ?int $financialYearId = null): array
    {
        $categories = FixedAssetCategory::query()->where('company_id', $companyId)->orderBy('code')->get();
        $assets = FixedAsset::query()
            ->where('company_id', $companyId)
            ->with(['category', 'branch', 'costCentre'])
            ->orderBy('asset_code')
            ->get();

        $grossActive = 0;
        $accumDepActive = 0;
        $impairmentActive = 0;
        $nbvTotal = 0;
        $itWdvTotal = 0;
        $disposalGainLossNet = 0;

        foreach ($assets as $a) {
            if (in_array($a->status, ['DISPOSED', 'WRITTEN_OFF'], true)) {
                $disposalGainLossNet += $a->disposal_gain_loss_minor;
                continue;
            }
            $grossActive += $a->gross_cost_minor;
            $accumDepActive += $a->accumulated_dep_book_minor;
            $impairmentActive += $a->impairment_loss_minor;
            $nbvTotal += $a->net_book_value_minor;
            $itWdvTotal += max(0, $a->it_act_opening_wdv_minor - $a->it_act_accumulated_dep_minor);
        }

        $depHistory = FixedAssetDepreciationEntry::query()
            ->where('company_id', $companyId)
            ->when($financialYearId !== null, fn ($q) => $q->where('financial_year_id', $financialYearId))
            ->with('asset')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $movements = FixedAssetMovement::query()
            ->where('company_id', $companyId)
            ->with('asset')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return [
            'summary' => [
                'total_assets_count' => $assets->count(),
                'active_assets_count' => $assets->whereIn('status', ['ACTIVE', 'FULLY_DEPRECIATED'])->count(),
                'gross_block_minor' => $grossActive,
                'accumulated_depreciation_minor' => $accumDepActive,
                'impairment_loss_minor' => $impairmentActive,
                'net_book_value_minor' => $nbvTotal,
                'it_act_closing_wdv_minor' => $itWdvTotal,
                'disposal_gain_loss_net_minor' => $disposalGainLossNet,
            ],
            'categories' => $categories,
            'assets' => $assets,
            'depreciation_entries' => $depHistory,
            'movements' => $movements,
        ];
    }

    private function computeSlmMinor(FixedAsset $asset, int $daysUsed, int $fyDays): int
    {
        $depreciableBase = $asset->gross_cost_minor - $asset->salvage_value_minor;
        $annualDep = bcdiv(bcmul((string) $depreciableBase, '12', 8), (string) max(1, $asset->useful_life_months), 8);
        $periodDep = bcdiv(bcmul($annualDep, (string) $daysUsed, 8), (string) max(1, $fyDays), 8);

        return $this->roundHalfUpInt($periodDep);
    }

    private function computeWdvBooksMinor(FixedAsset $asset, int $daysUsed, int $fyDays): int
    {
        if ($asset->book_rate_bps !== null && $asset->book_rate_bps > 0) {
            $annualRate = bcdiv((string) $asset->book_rate_bps, '10000', 8);
        } else {
            // Schedule II formula: R = 1 - (Salvage / Gross)^(1 / Years)
            $years = max(1.0, $asset->useful_life_months / 12.0);
            $salvageRatio = max(1, $asset->salvage_value_minor) / max(1, $asset->gross_cost_minor);
            $rateFloat = 1.0 - pow($salvageRatio, 1.0 / $years);
            $annualRate = number_format(max(0.0, min(1.0, $rateFloat)), 6, '.', '');
        }

        $annualDep = bcmul((string) $asset->net_book_value_minor, $annualRate, 8);
        $periodDep = bcdiv(bcmul($annualDep, (string) $daysUsed, 8), (string) max(1, $fyDays), 8);

        return $this->roundHalfUpInt($periodDep);
    }

    private function inclusiveDays(string $start, string $end): int
    {
        $s = strtotime($start);
        $e = strtotime($end);
        if ($s === false || $e === false || $e < $s) {
            return 0;
        }

        return (int) round(($e - $s) / 86400) + 1;
    }

    private function roundHalfUpInt(string $decimalString): int
    {
        $negative = str_starts_with($decimalString, '-');
        $absValue = ltrim($decimalString, '+-');
        if (! str_contains($absValue, '.')) {
            return $negative ? -(int) $absValue : (int) $absValue;
        }
        [$whole, $frac] = explode('.', $absValue, 2);
        $roundedAbs = $whole === '' ? '0' : $whole;
        if (isset($frac[0]) && (int) $frac[0] >= 5) {
            $roundedAbs = bcadd($roundedAbs, '1', 0);
        }
        $res = (int) $roundedAbs;

        return $negative ? -$res : $res;
    }
}
