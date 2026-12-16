<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Inventory\Models\Bom;
use App\Domains\Inventory\Models\LandedCostItem;
use App\Domains\Inventory\Models\LandedCostVoucher;
use App\Domains\Inventory\Models\MrpRun;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Models\WorkCentre;
use Illuminate\Support\Facades\DB;

/**
 * SAP B1 / Odoo-grade Landed Cost Capitalization onto Stock Cost Lots and
 * Multi-Level BOM Material Requirements Planning (MRP) Netting Engine.
 */
final class LandedCostAndMrpService
{
    public function __construct(
        private readonly LedgerService $ledger,
    ) {}

    /**
     * Allocate freight/customs/insurance charges across open StockCostLots by VALUE or QUANTITY
     * and capitalize directly into Inventory Asset GL.
     *
     * @param list<int> $lotIds
     */
    public function applyLandedCost(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $costDate,
        int $clearingAccountId,
        int $totalChargeMinor,
        array $lotIds,
        string $basis = 'VALUE',
        string $actor = 'system',
    ): LandedCostVoucher {
        $mode = strtoupper(trim($basis));
        if (! in_array($mode, ['VALUE', 'QUANTITY'], true)) {
            throw new AccountingValidationException("allocation_basis must be VALUE or QUANTITY.");
        }
        if ($totalChargeMinor <= 0 || $lotIds === []) {
            throw new AccountingValidationException('Landed cost requires positive charge and at least 1 stock lot.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $costDate, $clearingAccountId, $totalChargeMinor, $lotIds, $mode, $actor
        ): LandedCostVoucher {
            $lots = StockCostLot::query()
                ->where('company_id', $companyId)
                ->whereIn('id', $lotIds)
                ->where('is_exhausted', false)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($lots->isEmpty()) {
                throw new AccountingValidationException('No active stock cost lots found for landed cost allocation.');
            }

            $weights = [];
            $weightSum = '0.000000';
            foreach ($lots as $lot) {
                $qty = (string) $lot->remaining_qty;
                $w = $mode === 'VALUE'
                    ? bcmul($qty, (string) $lot->unit_cost_minor, 6)
                    : $qty;
                $weights[$lot->id] = $w;
                $weightSum = bcadd($weightSum, $w, 6);
            }

            if (bccomp($weightSum, '0', 6) <= 0) {
                throw new AccountingValidationException('Total weight/value of selected lots must be > 0.');
            }

            $inventoryAssetId = (int) Account::query()
                ->where('company_id', $companyId)
                ->where('code', '1101')
                ->value('id');

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: 'JOURNAL',
                voucherDate: $costDate,
                lines: [
                    new VoucherLineData($inventoryAssetId, 'DR', $totalChargeMinor, lineNarration: 'Capitalized Landed Cost'),
                    new VoucherLineData($clearingAccountId, 'CR', $totalChargeMinor, lineNarration: 'Freight / Customs Clearing'),
                ],
                narration: 'Landed Cost Allocation to Stock Valuation',
                actor: $actor,
            );

            $lc = LandedCostVoucher::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'voucher_no' => 'LC-'.str_pad((string) $voucher->id, 5, '0', STR_PAD_LEFT),
                'cost_date' => $costDate,
                'allocation_basis' => $mode,
                'total_charge_minor' => $totalChargeMinor,
                'clearing_account_id' => $clearingAccountId,
                'journal_voucher_id' => $voucher->id,
            ]);

            $allocatedSoFar = 0;
            $lastIdx = $lots->count() - 1;
            foreach ($lots->values() as $idx => $lot) {
                if ($idx === $lastIdx) {
                    $alloc = $totalChargeMinor - $allocatedSoFar;
                } else {
                    $ratio = bcdiv($weights[$lot->id], $weightSum, 8);
                    $alloc = (int) round((float) bcmul((string) $totalChargeMinor, $ratio, 4));
                    $allocatedSoFar += $alloc;
                }

                $oldUnitCost = $lot->unit_cost_minor;
                $perUnitAdd = (int) round((float) bcdiv((string) $alloc, (string) $lot->remaining_qty, 4));
                $newUnitCost = $oldUnitCost + $perUnitAdd;

                $lot->unit_cost_minor = $newUnitCost;
                $lot->save();

                LandedCostItem::query()->create([
                    'landed_cost_voucher_id' => $lc->id,
                    'stock_cost_lot_id' => $lot->id,
                    'allocated_charge_minor' => $alloc,
                    'old_unit_cost_minor' => $oldUnitCost,
                    'new_unit_cost_minor' => $newUnitCost,
                ]);
            }

            return $lc->fresh('items');
        });
    }

    public function createWorkCentre(
        int $companyId,
        string $code,
        string $name,
        int $hourlyCostMinor = 0,
        string $dailyCapacityHours = '8.00',
    ): WorkCentre {
        return WorkCentre::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim($code)),
            'name' => trim($name),
            'hourly_cost_minor' => max(0, $hourlyCostMinor),
            'daily_capacity_hours' => $dailyCapacityHours,
            'is_active' => true,
        ]);
    }

    /**
     * Multi-Level BOM Explosion + Net Requirements MRP Engine.
     *
     * @param list<array{item_id:int, qty:string|int}> $demands
     */
    public function runMrpNetting(int $companyId, string $runDate, array $demands): MrpRun
    {
        if ($demands === []) {
            throw new AccountingValidationException('MRP requires at least 1 demand item.');
        }

        $bomsByFinished = Bom::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->with('components')
            ->get()
            ->keyBy('finished_item_id');

        $onHandMap = DB::table('stock_cost_lots')
            ->where('company_id', $companyId)
            ->where('is_exhausted', false)
            ->groupBy('item_id')
            ->selectRaw('item_id, SUM(remaining_qty) as qty_avail')
            ->pluck('qty_avail', 'item_id')
            ->map(fn ($v) => (string) $v)
            ->all();

        $netPlan = [];
        $explode = function (int $itemId, string $grossQty, int $depth, array $visited) use (
            &$explode, $bomsByFinished, &$onHandMap, &$netPlan
        ): void {
            if ($depth > 8 || isset($visited[$itemId])) {
                return;
            }
            $visited[$itemId] = true;

            $avail = $onHandMap[$itemId] ?? '0.000000';
            if (bccomp($avail, $grossQty, 6) >= 0) {
                $onHandMap[$itemId] = bcsub($avail, $grossQty, 6);

                return;
            }

            $shortage = bcsub($grossQty, $avail, 6);
            $onHandMap[$itemId] = '0.000000';

            $bom = $bomsByFinished->get($itemId);
            $action = $bom ? 'PRODUCE' : 'PROCURE';

            $existing = $netPlan[$itemId]['shortage_qty'] ?? '0.000000';
            $netPlan[$itemId] = [
                'item_id' => $itemId,
                'action' => $action,
                'bom_id' => $bom?->id,
                'shortage_qty' => bcadd($existing, $shortage, 6),
                'level' => $depth,
            ];

            if ($bom) {
                $batches = bcdiv($shortage, (string) $bom->output_qty, 6);
                foreach ($bom->components as $comp) {
                    if ($comp->is_byproduct) {
                        continue;
                    }
                    $scrapMult = bcadd('1', bcdiv((string) $comp->scrap_pct_bps, '10000', 6), 6);
                    $compNeed = bcmul(bcmul($batches, (string) $comp->qty_required, 6), $scrapMult, 6);
                    $explode((int) $comp->component_item_id, $compNeed, $depth + 1, $visited);
                }
            }
        };

        foreach ($demands as $d) {
            $explode((int) $d['item_id'], bcadd((string) $d['qty'], '0', 6), 0, []);
        }

        return MrpRun::query()->create([
            'company_id' => $companyId,
            'run_no' => 'MRP-'.strtoupper(substr(md5($runDate.microtime(true)), 0, 8)),
            'run_date' => $runDate,
            'demand_json' => $demands,
            'net_requirements_json' => array_values($netPlan),
            'status' => 'PLANNED',
        ]);
    }
}
