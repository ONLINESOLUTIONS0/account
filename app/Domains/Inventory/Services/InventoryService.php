<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Inventory\Exceptions\InsufficientStockException;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\ItemBatch;
use App\Domains\Inventory\Models\ItemBundleComponent;
use App\Domains\Inventory\Models\ItemSerial;
use App\Domains\Inventory\Models\StockCostLot;
use App\Domains\Inventory\Models\StockMovement;
use App\Domains\Inventory\Models\Unit;
use App\Domains\Inventory\Models\UnitConversion;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Core Inventory Engine: Multi-Unit, Multi-Godown, Batch/Expiry, Serial/IMEI,
 * Composite Bundles, FIFO/AVCO/LIFO Cost Lots, Inter-Godown Transfers, and Stock Verification.
 */
final class InventoryService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogService $auditLog,
    ) {}

    public function createUnit(int $companyId, string $code, string $name, int $decimalPlaces = 2): Unit
    {
        Company::query()->findOrFail($companyId);

        return Unit::query()->firstOrCreate(
            ['company_id' => $companyId, 'code' => strtoupper(trim($code))],
            ['name' => trim($name), 'decimal_places' => $decimalPlaces]
        );
    }

    public function addUnitConversion(
        int $companyId,
        int $fromUnitId,
        int $toUnitId,
        string|int $factor,
        ?int $itemId = null,
    ): UnitConversion {
        if (bccomp((string) $factor, '0', 6) <= 0) {
            throw new AccountingValidationException('Unit conversion factor must be > 0.');
        }

        Unit::query()->where('company_id', $companyId)->findOrFail($fromUnitId);
        Unit::query()->where('company_id', $companyId)->findOrFail($toUnitId);
        if ($itemId !== null) {
            Item::query()->where('company_id', $companyId)->findOrFail($itemId);
        }

        return UnitConversion::query()->create([
            'company_id' => $companyId,
            'item_id' => $itemId,
            'from_unit_id' => $fromUnitId,
            'to_unit_id' => $toUnitId,
            'conversion_factor' => bcadd((string) $factor, '0', 6),
        ]);
    }

    public function convertToBaseQty(int $companyId, Item $item, string|int $qty, ?int $unitId = null): string
    {
        $qtyStr = bcadd((string) $qty, '0', 6);
        if (bccomp($qtyStr, '0', 6) <= 0) {
            throw new AccountingValidationException('Quantity must be > 0.');
        }
        if ($unitId === null || $unitId === $item->base_unit_id) {
            return $qtyStr;
        }

        // 1. Item-specific forward or inverse conversion
        $conv = UnitConversion::query()
            ->where('company_id', $companyId)
            ->where('item_id', $item->id)
            ->where('from_unit_id', $unitId)
            ->where('to_unit_id', $item->base_unit_id)
            ->first();

        if (! $conv) {
            // 2. Global forward conversion
            $conv = UnitConversion::query()
                ->where('company_id', $companyId)
                ->whereNull('item_id')
                ->where('from_unit_id', $unitId)
                ->where('to_unit_id', $item->base_unit_id)
                ->first();
        }

        if ($conv) {
            return bcmul($qtyStr, (string) $conv->conversion_factor, 6);
        }

        // 3. Inverse conversion (base -> unitId)
        $inv = UnitConversion::query()
            ->where('company_id', $companyId)
            ->where(fn ($q) => $q->where('item_id', $item->id)->orWhereNull('item_id'))
            ->where('from_unit_id', $item->base_unit_id)
            ->where('to_unit_id', $unitId)
            ->orderByRaw('item_id IS NULL ASC')
            ->first();

        if ($inv) {
            return bcdiv($qtyStr, (string) $inv->conversion_factor, 6);
        }

        throw new AccountingValidationException("No unit conversion defined from unit {$unitId} to base unit {$item->base_unit_id}.");
    }

    public function createGodown(
        int $companyId,
        int $branchId,
        string $code,
        string $name,
        bool $isDefault = false,
        ?string $address = null,
        string $actor = 'system',
    ): Godown {
        Branch::query()->where('company_id', $companyId)->findOrFail($branchId);

        return DB::transaction(function () use ($companyId, $branchId, $code, $name, $isDefault, $address, $actor): Godown {
            if ($isDefault) {
                Godown::query()->where('company_id', $companyId)->update(['is_default' => false]);
            }

            $godown = Godown::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'code' => strtoupper(trim($code)),
                'name' => trim($name),
                'address' => $address,
                'is_default' => $isDefault,
                'is_active' => true,
            ]);

            $this->auditLog->append($companyId, 'GODOWN', $godown->id, 'CREATE', $actor, after: $godown->toArray());

            return $godown;
        });
    }

    /**
     * @param list<array{component_item_id:int, quantity:string|int}> $bundleComponents
     */
    public function createItem(
        int $companyId,
        string $sku,
        string $name,
        int $baseUnitId,
        string $itemType = 'GOODS',
        ?string $barcode = null,
        ?string $hsnSac = null,
        int $gstRateBps = 1800,
        ?int $secondaryUnitId = null,
        string $valuationMethod = 'FIFO',
        bool $trackBatches = false,
        bool $trackExpiry = false,
        bool $trackSerials = false,
        bool $allowNegativeStock = false,
        int $standardCostMinor = 0,
        int $sellingPriceMinor = 0,
        int $mrpMinor = 0,
        string|int $reorderLevelQty = '0',
        ?array $attributes = null,
        array $bundleComponents = [],
        string $actor = 'system',
        ?string $category = null,
    ): Item {
        return DB::transaction(function () use (
            $companyId, $sku, $name, $baseUnitId, $itemType, $barcode, $hsnSac,
            $gstRateBps, $secondaryUnitId, $valuationMethod, $trackBatches, $trackExpiry,
            $trackSerials, $allowNegativeStock, $standardCostMinor, $sellingPriceMinor,
            $mrpMinor, $reorderLevelQty, $attributes, $bundleComponents, $actor, $category
        ): Item {
            Unit::query()->where('company_id', $companyId)->findOrFail($baseUnitId);
            $sysAcc = Account::query()
                ->where('company_id', $companyId)
                ->whereIn('code', ['1101', '4001', '5001'])
                ->pluck('id', 'code');

            $type = strtoupper(trim($itemType));
            $item = Item::query()->create([
                'company_id' => $companyId,
                'item_type' => $type,
                'sku' => strtoupper(trim($sku)),
                'barcode' => $barcode ? trim($barcode) : null,
                'name' => trim($name),
                'category' => $category !== null && trim($category) !== '' ? trim($category) : null,
                'hsn_sac' => $hsnSac,
                'gst_rate_bps' => $gstRateBps,
                'base_unit_id' => $baseUnitId,
                'secondary_unit_id' => $secondaryUnitId,
                'valuation_method' => strtoupper(trim($valuationMethod)),
                'track_batches' => $trackBatches || $trackExpiry,
                'track_expiry' => $trackExpiry,
                'track_serials' => $trackSerials,
                'allow_negative_stock' => $allowNegativeStock,
                'standard_cost_minor' => $standardCostMinor,
                'selling_price_minor' => $sellingPriceMinor,
                'mrp_minor' => $mrpMinor,
                'reorder_level_qty' => bcadd((string) $reorderLevelQty, '0', 6),
                'attributes_json' => $attributes,
                'inventory_account_id' => $sysAcc['1101'] ?? null,
                'sales_account_id' => $sysAcc['4001'] ?? null,
                'purchase_account_id' => $sysAcc['5001'] ?? null,
                'is_active' => true,
            ]);

            if ($type === 'BUNDLE') {
                foreach ($bundleComponents as $comp) {
                    Item::query()->where('company_id', $companyId)->findOrFail((int) $comp['component_item_id']);
                    ItemBundleComponent::query()->create([
                        'bundle_item_id' => $item->id,
                        'component_item_id' => (int) $comp['component_item_id'],
                        'quantity' => bcadd((string) $comp['quantity'], '0', 6),
                    ]);
                }
            }

            $fresh = $item->fresh(['baseUnit', 'bundleComponents']);
            $this->auditLog->append($companyId, 'ITEM', $fresh->id, 'CREATE', $actor, after: $fresh->toArray());

            return $fresh;
        });
    }

    /**
     * Record inward stock receipt, creating batch/serial records and a cost lot layer.
     *
     * @param list<string> $serialNos
     */
    public function recordInward(
        int $companyId,
        int $branchId,
        int $godownId,
        int $itemId,
        string|int $qty,
        int $unitCostMinor,
        string $movementDate,
        string $movementType = 'PURCHASE_IN',
        ?int $unitId = null,
        ?string $batchNo = null,
        ?string $mfgDate = null,
        ?string $expiryDate = null,
        array $serialNos = [],
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $voucherId = null,
        ?string $notes = null,
    ): StockMovement {
        return DB::transaction(function () use (
            $companyId, $branchId, $godownId, $itemId, $qty, $unitCostMinor,
            $movementDate, $movementType, $unitId, $batchNo, $mfgDate, $expiryDate,
            $serialNos, $referenceType, $referenceId, $voucherId, $notes
        ): StockMovement {
            $item = Item::query()->where('company_id', $companyId)->findOrFail($itemId);
            if ($item->item_type === 'SERVICE') {
                throw new AccountingValidationException("Service item {$item->sku} cannot hold physical inventory.");
            }
            Godown::query()->where('company_id', $companyId)->findOrFail($godownId);

            $baseQty = $this->convertToBaseQty($companyId, $item, $qty, $unitId);
            // Convert unitCostMinor when inward unit != base unit (so cost is always per base unit!).
            $baseUnitCost = $unitCostMinor;
            if ($unitId !== null && $unitId !== $item->base_unit_id) {
                $totalVal = bcmul((string) $qty, (string) $unitCostMinor, 6);
                $baseUnitCost = $this->roundHalfUpInt(bcdiv($totalVal, $baseQty, 6));
            }

            $batchId = null;
            if ($item->track_batches) {
                if ($batchNo === null || trim($batchNo) === '') {
                    throw new AccountingValidationException("Item {$item->sku} requires batch_no.");
                }
                if ($item->track_expiry && $expiryDate === null) {
                    throw new AccountingValidationException("Item {$item->sku} requires expiry_date.");
                }
                $batch = ItemBatch::query()
                    ->where('company_id', $companyId)
                    ->where('item_id', $itemId)
                    ->where('godown_id', $godownId)
                    ->where('batch_no', trim($batchNo))
                    ->lockForUpdate()
                    ->first();

                if (! $batch) {
                    $batch = ItemBatch::query()->create([
                        'company_id' => $companyId,
                        'item_id' => $itemId,
                        'godown_id' => $godownId,
                        'batch_no' => trim($batchNo),
                        'mfg_date' => $mfgDate,
                        'expiry_date' => $expiryDate,
                        'qty_on_hand' => '0.000000',
                    ]);
                }
                $batch->qty_on_hand = bcadd((string) $batch->qty_on_hand, $baseQty, 6);
                $batch->save();
                $batchId = $batch->id;
            }

            if ($item->track_serials) {
                $expectedCount = (int) $baseQty;
                if (bccomp($baseQty, (string) $expectedCount, 6) !== 0 || count($serialNos) !== $expectedCount) {
                    throw new AccountingValidationException(
                        "Serial-tracked item {$item->sku} requires exactly {$expectedCount} serial numbers."
                    );
                }
                foreach ($serialNos as $sn) {
                    ItemSerial::query()->create([
                        'company_id' => $companyId,
                        'item_id' => $itemId,
                        'godown_id' => $godownId,
                        'batch_id' => $batchId,
                        'serial_no' => trim($sn),
                        'status' => 'IN_STOCK',
                        'unit_cost_minor' => $baseUnitCost,
                        'last_document_id' => $referenceType === 'COMMERCIAL_DOC' ? $referenceId : null,
                    ]);
                }
            }

            $totalCost = $this->roundHalfUpInt(bcmul($baseQty, (string) $baseUnitCost, 6));

            $movement = StockMovement::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'godown_id' => $godownId,
                'item_id' => $itemId,
                'batch_id' => $batchId,
                'movement_date' => $movementDate,
                'movement_type' => $movementType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'voucher_id' => $voucherId,
                'qty_delta' => $baseQty,
                'unit_cost_minor' => $baseUnitCost,
                'total_cost_minor' => $totalCost,
                'notes' => $notes,
            ]);

            StockCostLot::query()->create([
                'company_id' => $companyId,
                'item_id' => $itemId,
                'godown_id' => $godownId,
                'batch_id' => $batchId,
                'receipt_date' => $movementDate,
                'source_movement_id' => $movement->id,
                'original_qty' => $baseQty,
                'remaining_qty' => $baseQty,
                'unit_cost_minor' => $baseUnitCost,
                'is_exhausted' => false,
            ]);

            return $movement;
        });
    }

    /**
     * Record outward stock consumption using FIFO, LIFO, or AVCO with FOR UPDATE locking.
     *
     * @param list<string> $serialNos
     * @return array{total_cost_minor: int, unit_cost_minor: int, base_qty: string, movement_ids: list<int>}
     */
    public function recordOutward(
        int $companyId,
        int $branchId,
        int $godownId,
        int $itemId,
        string|int $qty,
        string $movementDate,
        string $movementType = 'SALES_OUT',
        ?int $unitId = null,
        ?string $batchNo = null,
        array $serialNos = [],
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $voucherId = null,
        ?string $notes = null,
    ): array {
        return DB::transaction(function () use (
            $companyId, $branchId, $godownId, $itemId, $qty, $movementDate,
            $movementType, $unitId, $batchNo, $serialNos, $referenceType,
            $referenceId, $voucherId, $notes
        ): array {
            $item = Item::query()->where('company_id', $companyId)->with('bundleComponents')->findOrFail($itemId);
            if ($item->item_type === 'SERVICE') {
                return ['total_cost_minor' => 0, 'unit_cost_minor' => 0, 'base_qty' => '0.000000', 'movement_ids' => []];
            }

            if ($item->item_type === 'BUNDLE') {
                $bundleQty = bcadd((string) $qty, '0', 6);
                $totalCost = 0;
                $movIds = [];
                foreach ($item->bundleComponents as $comp) {
                    $compQty = bcmul($bundleQty, (string) $comp->quantity, 6);
                    $res = $this->recordOutward(
                        companyId: $companyId,
                        branchId: $branchId,
                        godownId: $godownId,
                        itemId: $comp->component_item_id,
                        qty: $compQty,
                        movementDate: $movementDate,
                        movementType: $movementType,
                        referenceType: $referenceType,
                        referenceId: $referenceId,
                        voucherId: $voucherId,
                        notes: "Bundle {$item->sku} component",
                    );
                    $totalCost += $res['total_cost_minor'];
                    array_push($movIds, ...$res['movement_ids']);
                }

                return [
                    'total_cost_minor' => $totalCost,
                    'unit_cost_minor' => $this->roundHalfUpInt(bcdiv((string) $totalCost, $bundleQty, 6)),
                    'base_qty' => $bundleQty,
                    'movement_ids' => $movIds,
                ];
            }

            $baseQty = $this->convertToBaseQty($companyId, $item, $qty, $unitId);
            $batchId = null;
            if ($item->track_batches) {
                if ($batchNo === null || trim($batchNo) === '') {
                    throw new AccountingValidationException("Item {$item->sku} requires batch_no on outward.");
                }
                $batch = ItemBatch::query()
                    ->where('company_id', $companyId)
                    ->where('item_id', $itemId)
                    ->where('godown_id', $godownId)
                    ->where('batch_no', trim($batchNo))
                    ->lockForUpdate()
                    ->first();
                if (! $batch || bccomp((string) $batch->qty_on_hand, $baseQty, 6) < 0) {
                    throw new InsufficientStockException("Insufficient batch stock for {$item->sku} batch {$batchNo}.");
                }
                $batch->qty_on_hand = bcsub((string) $batch->qty_on_hand, $baseQty, 6);
                $batch->save();
                $batchId = $batch->id;
            }

            if ($item->track_serials) {
                $expectedCount = (int) $baseQty;
                if (bccomp($baseQty, (string) $expectedCount, 6) !== 0 || count($serialNos) !== $expectedCount) {
                    throw new AccountingValidationException("Item {$item->sku} requires {$expectedCount} serial numbers on outward.");
                }
                $newStatus = $movementType === 'JOB_WORK_ISSUE' ? 'ISSUED_JOB_WORK' : 'SOLD';
                foreach ($serialNos as $sn) {
                    $serial = ItemSerial::query()
                        ->where('company_id', $companyId)
                        ->where('item_id', $itemId)
                        ->where('godown_id', $godownId)
                        ->where('serial_no', trim($sn))
                        ->where('status', 'IN_STOCK')
                        ->lockForUpdate()
                        ->first();
                    if (! $serial) {
                        throw new InsufficientStockException("Serial {$sn} for {$item->sku} not in stock at godown {$godownId}.");
                    }
                    $serial->status = $newStatus;
                    $serial->save();
                }
            }

            $lotQuery = StockCostLot::query()
                ->where('company_id', $companyId)
                ->where('item_id', $itemId)
                ->where('godown_id', $godownId)
                ->where('is_exhausted', false);

            if ($batchId !== null) {
                $lotQuery->where('batch_id', $batchId);
            }

            if ($item->valuation_method === 'LIFO') {
                $lotQuery->orderByDesc('receipt_date')->orderByDesc('id');
            } else {
                $lotQuery->orderBy('receipt_date')->orderBy('id');
            }

            $lots = $lotQuery->lockForUpdate()->get();
            $totalAvail = '0.000000';
            foreach ($lots as $lot) {
                $totalAvail = bcadd($totalAvail, (string) $lot->remaining_qty, 6);
            }

            if (bccomp($totalAvail, $baseQty, 6) < 0 && ! $item->allow_negative_stock) {
                throw new InsufficientStockException(
                    "Insufficient stock for {$item->sku} at godown {$godownId}: requested {$baseQty}, available {$totalAvail}."
                );
            }

            $consumedCost = 0;
            if ($item->valuation_method === 'AVCO' && bccomp($totalAvail, '0', 6) > 0) {
                $totalPoolValue = '0.000000';
                foreach ($lots as $lot) {
                    $totalPoolValue = bcadd($totalPoolValue, bcmul((string) $lot->remaining_qty, (string) $lot->unit_cost_minor, 6), 6);
                }
                $avgRate = bcdiv($totalPoolValue, $totalAvail, 6);
                $consumedCost = $this->roundHalfUpInt(bcmul($baseQty, $avgRate, 6));

                // Deplete lots FIFO-order at their recorded remaining qty so total inventory pool stays exact.
                $remToDeduct = $baseQty;
                foreach ($lots as $lot) {
                    if (bccomp($remToDeduct, '0', 6) <= 0) {
                        break;
                    }
                    $take = bccomp((string) $lot->remaining_qty, $remToDeduct, 6) >= 0
                        ? $remToDeduct
                        : (string) $lot->remaining_qty;
                    $lot->remaining_qty = bcsub((string) $lot->remaining_qty, $take, 6);
                    if (bccomp((string) $lot->remaining_qty, '0', 6) <= 0) {
                        $lot->is_exhausted = true;
                    }
                    $lot->save();
                    $remToDeduct = bcsub($remToDeduct, $take, 6);
                }
            } else {
                $remToDeduct = $baseQty;
                foreach ($lots as $lot) {
                    if (bccomp($remToDeduct, '0', 6) <= 0) {
                        break;
                    }
                    $take = bccomp((string) $lot->remaining_qty, $remToDeduct, 6) >= 0
                        ? $remToDeduct
                        : (string) $lot->remaining_qty;
                    $lotCost = $this->roundHalfUpInt(bcmul($take, (string) $lot->unit_cost_minor, 6));
                    $consumedCost += $lotCost;

                    $lot->remaining_qty = bcsub((string) $lot->remaining_qty, $take, 6);
                    if (bccomp((string) $lot->remaining_qty, '0', 6) <= 0) {
                        $lot->is_exhausted = true;
                    }
                    $lot->save();
                    $remToDeduct = bcsub($remToDeduct, $take, 6);
                }

                if (bccomp($remToDeduct, '0', 6) > 0) {
                    $consumedCost += $this->roundHalfUpInt(bcmul($remToDeduct, (string) $item->standard_cost_minor, 6));
                }
            }

            $avgOutUnitCost = $this->roundHalfUpInt(bcdiv((string) $consumedCost, $baseQty, 6));

            $movement = StockMovement::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'godown_id' => $godownId,
                'item_id' => $itemId,
                'batch_id' => $batchId,
                'movement_date' => $movementDate,
                'movement_type' => $movementType,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'voucher_id' => $voucherId,
                'qty_delta' => '-'.$baseQty,
                'unit_cost_minor' => $avgOutUnitCost,
                'total_cost_minor' => $consumedCost,
                'notes' => $notes,
            ]);

            return [
                'total_cost_minor' => $consumedCost,
                'unit_cost_minor' => $avgOutUnitCost,
                'base_qty' => $baseQty,
                'movement_ids' => [$movement->id],
            ];
        });
    }

    /**
     * Transfer stock between godowns preserving exact FIFO/AVCO/LIFO valuation cost.
     *
     * @return array{out_cost_minor: int, unit_cost_minor: int}
     */
    public function transferStock(
        int $companyId,
        int $branchId,
        int $itemId,
        int $fromGodownId,
        int $toGodownId,
        string|int $qty,
        string $transferDate,
        ?int $unitId = null,
        ?string $batchNo = null,
        string $notes = 'Inter-godown stock transfer',
    ): array {
        if ($fromGodownId === $toGodownId) {
            throw new AccountingValidationException('Source and destination godowns must differ.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $itemId, $fromGodownId, $toGodownId, $qty, $transferDate, $unitId, $batchNo, $notes
        ): array {
            $out = $this->recordOutward(
                companyId: $companyId,
                branchId: $branchId,
                godownId: $fromGodownId,
                itemId: $itemId,
                qty: $qty,
                movementDate: $transferDate,
                movementType: 'TRANSFER_OUT',
                unitId: $unitId,
                batchNo: $batchNo,
                notes: $notes,
            );

            $inBatchExpiry = null;
            if ($batchNo !== null) {
                $srcBatch = ItemBatch::query()
                    ->where('company_id', $companyId)
                    ->where('item_id', $itemId)
                    ->where('godown_id', $fromGodownId)
                    ->where('batch_no', $batchNo)
                    ->first();
                $inBatchExpiry = $srcBatch?->expiry_date?->format('Y-m-d');
            }

            $this->recordInward(
                companyId: $companyId,
                branchId: $branchId,
                godownId: $toGodownId,
                itemId: $itemId,
                qty: $out['base_qty'],
                unitCostMinor: $out['unit_cost_minor'],
                movementDate: $transferDate,
                movementType: 'TRANSFER_IN',
                batchNo: $batchNo,
                expiryDate: $inBatchExpiry,
                notes: $notes,
            );

            return [
                'out_cost_minor' => $out['total_cost_minor'],
                'unit_cost_minor' => $out['unit_cost_minor'],
            ];
        });
    }

    /**
     * Physical stock verification: adjusts differences against system stock and optionally posts STOCK_JOURNAL.
     *
     * @param list<array{item_id:int, counted_qty:string|int, batch_no?:string|null}> $counts
     */
    public function recordPhysicalVerification(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $godownId,
        string $countDate,
        array $counts,
        bool $postStockJournal = true,
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $godownId, $countDate, $counts, $postStockJournal, $actor
        ): array {
            $adjustments = [];
            $netInventoryDeltaMinor = 0;

            foreach ($counts as $c) {
                $itemId = (int) $c['item_id'];
                $item = Item::query()->where('company_id', $companyId)->findOrFail($itemId);
                $counted = bcadd((string) $c['counted_qty'], '0', 6);

                $systemQty = (string) DB::table('stock_movements')
                    ->where('company_id', $companyId)
                    ->where('godown_id', $godownId)
                    ->where('item_id', $itemId)
                    ->selectRaw("COALESCE(SUM(qty_delta), 0) AS qty")
                    ->value('qty');

                $diff = bcsub($counted, $systemQty, 6);
                $cmp = bccomp($diff, '0', 6);
                if ($cmp === 0) {
                    continue;
                }

                if ($cmp > 0) {
                    $mov = $this->recordInward(
                        companyId: $companyId,
                        branchId: $branchId,
                        godownId: $godownId,
                        itemId: $itemId,
                        qty: $diff,
                        unitCostMinor: $item->standard_cost_minor,
                        movementDate: $countDate,
                        movementType: 'ADJUSTMENT_IN',
                        batchNo: $c['batch_no'] ?? null,
                        notes: 'Physical stock verification surplus',
                    );
                    $netInventoryDeltaMinor += $mov->total_cost_minor;
                    $adjustments[] = ['item_id' => $itemId, 'delta' => $diff, 'cost_minor' => $mov->total_cost_minor];
                } else {
                    $shortQty = ltrim($diff, '-');
                    $out = $this->recordOutward(
                        companyId: $companyId,
                        branchId: $branchId,
                        godownId: $godownId,
                        itemId: $itemId,
                        qty: $shortQty,
                        movementDate: $countDate,
                        movementType: 'ADJUSTMENT_OUT',
                        batchNo: $c['batch_no'] ?? null,
                        notes: 'Physical stock verification shortage',
                    );
                    $netInventoryDeltaMinor -= $out['total_cost_minor'];
                    $adjustments[] = ['item_id' => $itemId, 'delta' => $diff, 'cost_minor' => -$out['total_cost_minor']];
                }
            }

            $voucherId = null;
            if ($postStockJournal && $netInventoryDeltaMinor !== 0) {
                $sysAcc = Account::query()->where('company_id', $companyId)->whereIn('code', ['1101', '5001'])->pluck('id', 'code');
                $amt = abs($netInventoryDeltaMinor);
                $lines = $netInventoryDeltaMinor > 0
                    ? [
                        new VoucherLineData((int) $sysAcc['1101'], 'DR', $amt, lineNarration: 'Stock Verification Surplus'),
                        new VoucherLineData((int) $sysAcc['5001'], 'CR', $amt, lineNarration: 'Stock Adjustment Offset'),
                    ]
                    : [
                        new VoucherLineData((int) $sysAcc['5001'], 'DR', $amt, lineNarration: 'Stock Verification Shortage'),
                        new VoucherLineData((int) $sysAcc['1101'], 'CR', $amt, lineNarration: 'Stock Adjustment Reduction'),
                    ];
                $voucher = $this->ledger->createVoucher(
                    companyId: $companyId,
                    branchId: $branchId,
                    financialYearId: $financialYearId,
                    voucherType: 'STOCK_JOURNAL',
                    voucherDate: $countDate,
                    lines: $lines,
                    narration: 'Physical Stock Verification Adjustment',
                    actor: $actor,
                );
                $voucherId = $voucher->id;
            }

            return ['adjustments' => $adjustments, 'voucher_id' => $voucherId];
        });
    }

    public function getStockSummary(int $companyId, ?int $godownId = null): array
    {
        $lotsQuery = DB::table('stock_cost_lots as l')
            ->join('items as i', 'i.id', '=', 'l.item_id')
            ->join('units as u', 'u.id', '=', 'i.base_unit_id')
            ->where('l.company_id', $companyId)
            ->where('l.is_exhausted', false);

        if ($godownId !== null) {
            $lotsQuery->where('l.godown_id', $godownId);
        }

        $rows = $lotsQuery
            ->groupBy('i.id', 'i.sku', 'i.name', 'i.valuation_method', 'u.code', 'i.reorder_level_qty')
            ->orderBy('i.sku')
            ->selectRaw('
                i.id AS item_id,
                i.sku,
                i.name,
                i.valuation_method,
                u.code AS unit_code,
                i.reorder_level_qty,
                COALESCE(SUM(l.remaining_qty), 0) AS qty_on_hand,
                COALESCE(ROUND(SUM(l.remaining_qty * l.unit_cost_minor)), 0) AS valuation_minor
            ')
            ->get();

        $totalValuation = 0;
        $itemsOut = [];
        foreach ($rows as $r) {
            $val = (int) $r->valuation_minor;
            $qty = (string) $r->qty_on_hand;
            $avgCost = bccomp($qty, '0', 6) > 0 ? $this->roundHalfUpInt(bcdiv((string) $val, $qty, 6)) : 0;
            $totalValuation += $val;
            $itemsOut[] = [
                'item_id' => (int) $r->item_id,
                'sku' => $r->sku,
                'name' => $r->name,
                'valuation_method' => $r->valuation_method,
                'unit_code' => $r->unit_code,
                'qty_on_hand' => $qty,
                'avg_unit_cost_minor' => $avgCost,
                'valuation_minor' => $val,
                'below_reorder' => bccomp((string) $r->reorder_level_qty, '0', 6) > 0
                    && bccomp($qty, (string) $r->reorder_level_qty, 6) <= 0,
            ];
        }

        return [
            'total_valuation_minor' => $totalValuation,
            'items' => $itemsOut,
        ];
    }

    public function getStockAgeing(int $companyId, ?string $asOfDate = null): array
    {
        $asOf = $asOfDate ?? date('Y-m-d');
        $lots = StockCostLot::query()
            ->where('company_id', $companyId)
            ->where('is_exhausted', false)
            ->get();

        $buckets = [
            '0_30_minor' => 0,
            '31_60_minor' => 0,
            '61_90_minor' => 0,
            '90_plus_minor' => 0,
        ];

        foreach ($lots as $lot) {
            $days = max(0, (int) ((strtotime($asOf) - strtotime($lot->receipt_date->format('Y-m-d'))) / 86400));
            $val = $this->roundHalfUpInt(bcmul((string) $lot->remaining_qty, (string) $lot->unit_cost_minor, 6));
            if ($days <= 30) {
                $buckets['0_30_minor'] += $val;
            } elseif ($days <= 60) {
                $buckets['31_60_minor'] += $val;
            } elseif ($days <= 90) {
                $buckets['61_90_minor'] += $val;
            } else {
                $buckets['90_plus_minor'] += $val;
            }
        }

        return [
            'as_of_date' => $asOf,
            'summary' => $buckets,
            'total_valuation_minor' => array_sum($buckets),
        ];
    }

    public function getBatchExpiryAlerts(int $companyId, ?string $asOfDate = null, int $withinDays = 30): array
    {
        $asOf = $asOfDate ?? date('Y-m-d');
        $cutoff = date('Y-m-d', strtotime($asOf." +{$withinDays} days"));

        return DB::table('item_batches as b')
            ->join('items as i', 'i.id', '=', 'b.item_id')
            ->join('godowns as g', 'g.id', '=', 'b.godown_id')
            ->where('b.company_id', $companyId)
            ->whereNotNull('b.expiry_date')
            ->where('b.qty_on_hand', '>', 0)
            ->where('b.expiry_date', '<=', $cutoff)
            ->orderBy('b.expiry_date')
            ->get([
                'b.id', 'i.sku', 'i.name as item_name', 'g.name as godown_name',
                'b.batch_no', 'b.expiry_date', 'b.qty_on_hand',
            ])
            ->map(function ($r) use ($asOf) {
                $arr = (array) $r;
                $arr['alert_status'] = $r->expiry_date <= $asOf ? 'EXPIRED' : 'EXPIRING_SOON';

                return $arr;
            })
            ->all();
    }

    public function getReorderAlerts(int $companyId): array
    {
        $items = Item::query()
            ->where('company_id', $companyId)
            ->where('item_type', 'GOODS')
            ->where('reorder_level_qty', '>', 0)
            ->get();

        $alerts = [];
        foreach ($items as $item) {
            $qty = (string) DB::table('stock_cost_lots')
                ->where('company_id', $companyId)
                ->where('item_id', $item->id)
                ->where('is_exhausted', false)
                ->selectRaw('COALESCE(SUM(remaining_qty), 0) AS qty')
                ->value('qty');

            if (bccomp($qty, (string) $item->reorder_level_qty, 6) <= 0) {
                $alerts[] = [
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'qty_on_hand' => $qty,
                    'reorder_level_qty' => $item->reorder_level_qty,
                ];
            }
        }

        return $alerts;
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
