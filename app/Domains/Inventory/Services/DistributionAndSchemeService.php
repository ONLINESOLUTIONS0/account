<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\RouteVisit;
use App\Domains\Inventory\Models\SalesRoute;
use App\Domains\Inventory\Models\SchemeClaim;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Models\TradeScheme;
use App\Domains\Inventory\Models\WarehouseBin;
use App\Domains\Organization\Models\Branch;
use App\Domains\Parties\Models\Party;
use Illuminate\Support\Facades\DB;

/**
 * Provides BUSY/Marg-grade Distribution controls: Warehouse Rack/Bin FEFO picking,
 * Buy-X-Get-Y & Slab Trade Schemes + Manufacturer Claims, and Salesman Beat Route visits.
 */
final class DistributionAndSchemeService
{
    public function createBin(
        int $companyId,
        int $godownId,
        string $rackCode,
        string $binCode,
        string|int $capacityQty = '0',
    ): WarehouseBin {
        Godown::query()->where('company_id', $companyId)->findOrFail($godownId);

        return WarehouseBin::query()->create([
            'company_id' => $companyId,
            'godown_id' => $godownId,
            'rack_code' => strtoupper(trim($rackCode)),
            'bin_code' => strtoupper(trim($binCode)),
            'capacity_qty' => bcadd((string) $capacityQty, '0', 6),
            'is_active' => true,
        ]);
    }

    public function assignLotToBin(int $companyId, int $lotId, int $binId): StockCostLot
    {
        $lot = StockCostLot::query()->where('company_id', $companyId)->findOrFail($lotId);
        $bin = WarehouseBin::query()->where('company_id', $companyId)->findOrFail($binId);

        if ($lot->godown_id !== $bin->godown_id) {
            throw new AccountingValidationException('Warehouse bin must belong to the same godown as the stock lot.');
        }

        $lot->bin_id = $bin->id;
        $lot->save();

        return $lot;
    }

    /**
     * Suggest First-Expiry-First-Out (FEFO) picking plan with Rack/Bin coordinates.
     *
     * @return array{item_id:int, requested_qty:string, allocated_qty:string, picks:list<array<string,mixed>>}
     */
    public function suggestFefoPick(int $companyId, int $godownId, int $itemId, string|int $requiredQty): array
    {
        $needed = bcadd((string) $requiredQty, '0', 6);
        if (bccomp($needed, '0', 6) <= 0) {
            throw new AccountingValidationException('requiredQty must be > 0.');
        }

        $lots = DB::table('stock_cost_lots as l')
            ->leftJoin('item_batches as b', 'b.id', '=', 'l.batch_id')
            ->leftJoin('warehouse_bins as wb', 'wb.id', '=', 'l.bin_id')
            ->where('l.company_id', $companyId)
            ->where('l.godown_id', $godownId)
            ->where('l.item_id', $itemId)
            ->where('l.is_exhausted', false)
            ->orderByRaw('CASE WHEN b.expiry_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('b.expiry_date')
            ->orderBy('l.receipt_date')
            ->orderBy('l.id')
            ->get([
                'l.id as lot_id', 'l.remaining_qty', 'l.unit_cost_minor',
                'b.batch_no', 'b.expiry_date', 'wb.rack_code', 'wb.bin_code',
            ]);

        $remainingToPick = $needed;
        $allocated = '0.000000';
        $picks = [];

        foreach ($lots as $lot) {
            if (bccomp($remainingToPick, '0', 6) <= 0) {
                break;
            }
            $avail = (string) $lot->remaining_qty;
            $take = bccomp($avail, $remainingToPick, 6) >= 0 ? $remainingToPick : $avail;

            $picks[] = [
                'lot_id' => (int) $lot->lot_id,
                'batch_no' => $lot->batch_no,
                'expiry_date' => $lot->expiry_date,
                'rack_code' => $lot->rack_code ?? 'UNASSIGNED',
                'bin_code' => $lot->bin_code ?? 'FLOOR',
                'pick_qty' => $take,
            ];

            $allocated = bcadd($allocated, $take, 6);
            $remainingToPick = bcsub($remainingToPick, $take, 6);
        }

        return [
            'item_id' => $itemId,
            'requested_qty' => $needed,
            'allocated_qty' => $allocated,
            'picks' => $picks,
        ];
    }

    public function createScheme(
        int $companyId,
        string $code,
        string $name,
        string $schemeType,
        string|int $minQty,
        string|int $freeQty = '0',
        int $discountBps = 0,
        ?int $itemId = null,
        string $validFrom = '2026-04-01',
        ?string $validTo = null,
    ): TradeScheme {
        $type = strtoupper(trim($schemeType));
        if (! in_array($type, ['BUY_X_GET_Y', 'SLAB_DISCOUNT', 'RATE_DIFF_CLAIM'], true)) {
            throw new AccountingValidationException("Invalid scheme_type: {$schemeType}");
        }
        if ($itemId !== null) {
            Item::query()->where('company_id', $companyId)->findOrFail($itemId);
        }

        return TradeScheme::query()->create([
            'company_id' => $companyId,
            'code' => strtoupper(trim($code)),
            'name' => trim($name),
            'scheme_type' => $type,
            'item_id' => $itemId,
            'min_qty' => bcadd((string) $minQty, '0', 6),
            'free_qty' => bcadd((string) $freeQty, '0', 6),
            'discount_bps' => max(0, $discountBps),
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'is_active' => true,
        ]);
    }

    /**
     * Evaluate active Buy-X-Get-Y & Slab Discount schemes for an order line.
     *
     * @return array{free_qty:string, discount_bps:int, discount_minor:int, applied_schemes:list<string>}
     */
    public function evaluateSchemes(
        int $companyId,
        int $itemId,
        string|int $orderQty,
        int $unitPriceMinor,
        string $asOfDate,
    ): array {
        $qtyStr = bcadd((string) $orderQty, '0', 6);
        $schemes = TradeScheme::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->where('valid_from', '<=', $asOfDate)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $asOfDate))
            ->where(fn ($q) => $q->whereNull('item_id')->orWhere('item_id', $itemId))
            ->orderByDesc('min_qty')
            ->get();

        $freeQtyTotal = '0.000000';
        $bestDiscountBps = 0;
        $applied = [];

        foreach ($schemes as $s) {
            if (bccomp($qtyStr, (string) $s->min_qty, 6) < 0) {
                continue;
            }
            if ($s->scheme_type === 'BUY_X_GET_Y' && bccomp((string) $s->free_qty, '0', 6) > 0) {
                $bundles = (int) floor((float) bcdiv($qtyStr, (string) $s->min_qty, 6));
                $earnedFree = bcmul((string) $bundles, (string) $s->free_qty, 6);
                $freeQtyTotal = bcadd($freeQtyTotal, $earnedFree, 6);
                $applied[] = $s->code;
            } elseif ($s->discount_bps > $bestDiscountBps) {
                $bestDiscountBps = $s->discount_bps;
                $applied[] = $s->code;
            }
        }

        $grossMinor = (int) round((float) bcmul($qtyStr, (string) $unitPriceMinor, 4));
        $discountMinor = $bestDiscountBps > 0 ? (int) round(($grossMinor * $bestDiscountBps) / 10000) : 0;

        return [
            'free_qty' => $freeQtyTotal,
            'discount_bps' => $bestDiscountBps,
            'discount_minor' => $discountMinor,
            'applied_schemes' => $applied,
        ];
    }

    public function recordSchemeClaim(
        int $companyId,
        int $schemeId,
        int $claimAmountMinor,
        string $claimDate,
        ?int $partyId = null,
    ): SchemeClaim {
        TradeScheme::query()->where('company_id', $companyId)->findOrFail($schemeId);
        if ($partyId !== null) {
            Party::query()->where('company_id', $companyId)->findOrFail($partyId);
        }

        return SchemeClaim::query()->create([
            'company_id' => $companyId,
            'trade_scheme_id' => $schemeId,
            'party_id' => $partyId,
            'claim_date' => $claimDate,
            'claim_amount_minor' => max(1, $claimAmountMinor),
            'status' => 'OPEN',
        ]);
    }

    public function createSalesRoute(
        int $companyId,
        int $branchId,
        string $routeCode,
        string $routeName,
        string $salesmanName,
        string $beatDay = 'DAILY',
    ): SalesRoute {
        Branch::query()->where('company_id', $companyId)->findOrFail($branchId);

        return SalesRoute::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'route_code' => strtoupper(trim($routeCode)),
            'route_name' => trim($routeName),
            'salesman_name' => trim($salesmanName),
            'beat_day' => strtoupper(trim($beatDay)),
            'is_active' => true,
        ]);
    }

    public function recordRouteVisit(
        int $companyId,
        int $routeId,
        int $partyId,
        string $visitDate,
        int $orderAmountMinor = 0,
        int $collectionMinor = 0,
        ?string $notes = null,
    ): RouteVisit {
        SalesRoute::query()->where('company_id', $companyId)->findOrFail($routeId);
        Party::query()->where('company_id', $companyId)->findOrFail($partyId);

        return RouteVisit::query()->create([
            'company_id' => $companyId,
            'sales_route_id' => $routeId,
            'party_id' => $partyId,
            'visit_date' => $visitDate,
            'order_amount_minor' => max(0, $orderAmountMinor),
            'collection_minor' => max(0, $collectionMinor),
            'notes' => $notes,
        ]);
    }
}
