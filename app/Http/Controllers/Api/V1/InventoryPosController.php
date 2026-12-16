<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\PosSession;
use App\Domains\Inventory\Models\Unit;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Inventory\Services\ManufacturingAndJobWorkService;
use App\Domains\Inventory\Services\PricingAndPosService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InventoryPosController extends Controller
{
    public function listUnits(int $companyId): JsonResponse
    {
        return response()->json(['data' => Unit::query()->where('company_id', $companyId)->orderBy('code')->get()]);
    }

    public function createUnit(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:24'],
            'name' => ['required', 'string', 'max:80'],
            'decimal_places' => ['nullable', 'integer', 'min:0', 'max:6'],
        ]);

        return response()->json([
            'data' => $inv->createUnit($companyId, $data['code'], $data['name'], (int) ($data['decimal_places'] ?? 2)),
        ], 201);
    }

    public function listGodowns(int $companyId): JsonResponse
    {
        return response()->json(['data' => Godown::query()->where('company_id', $companyId)->orderBy('code')->get()]);
    }

    public function createGodown(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $inv->createGodown(
                $companyId,
                (int) $data['branch_id'],
                $data['code'],
                $data['name'],
                (bool) ($data['is_default'] ?? false),
                actor: $this->actorEmail($request),
            ),
        ], 201);
    }

    public function listItems(int $companyId): JsonResponse
    {
        return response()->json([
            'data' => Item::query()->where('company_id', $companyId)->with(['baseUnit', 'bundleComponents'])->orderBy('sku')->get(),
        ]);
    }

    public function createItem(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:200'],
            'base_unit_id' => ['required', 'integer'],
            'item_type' => ['nullable', 'in:GOODS,SERVICE,BUNDLE'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'hsn_sac' => ['nullable', 'string', 'max:16'],
            'gst_rate_bps' => ['nullable', 'integer', 'min:0'],
            'valuation_method' => ['nullable', 'in:FIFO,AVCO,LIFO'],
            'track_batches' => ['nullable', 'boolean'],
            'track_expiry' => ['nullable', 'boolean'],
            'track_serials' => ['nullable', 'boolean'],
            'standard_cost_minor' => ['nullable', 'integer', 'min:0'],
            'selling_price_minor' => ['nullable', 'integer', 'min:0'],
            'reorder_level_qty' => ['nullable'],
            'attributes' => ['nullable', 'array'],
            'bundle_components' => ['nullable', 'array'],
        ]);

        return response()->json([
            'data' => $inv->createItem(
                companyId: $companyId,
                sku: $data['sku'],
                name: $data['name'],
                baseUnitId: (int) $data['base_unit_id'],
                itemType: $data['item_type'] ?? 'GOODS',
                barcode: $data['barcode'] ?? null,
                hsnSac: $data['hsn_sac'] ?? null,
                gstRateBps: (int) ($data['gst_rate_bps'] ?? 1800),
                valuationMethod: $data['valuation_method'] ?? 'FIFO',
                trackBatches: (bool) ($data['track_batches'] ?? false),
                trackExpiry: (bool) ($data['track_expiry'] ?? false),
                trackSerials: (bool) ($data['track_serials'] ?? false),
                standardCostMinor: (int) ($data['standard_cost_minor'] ?? 0),
                sellingPriceMinor: (int) ($data['selling_price_minor'] ?? 0),
                reorderLevelQty: $data['reorder_level_qty'] ?? '0',
                attributes: $data['attributes'] ?? null,
                bundleComponents: $data['bundle_components'] ?? [],
                actor: $this->actorEmail($request),
            ),
        ], 201);
    }

    public function stockInward(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'godown_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required'],
            'unit_cost_minor' => ['required', 'integer', 'min:0'],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'unit_id' => ['nullable', 'integer'],
            'batch_no' => ['nullable', 'string'],
            'expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'serial_nos' => ['nullable', 'array'],
        ]);

        try {
            $mov = $inv->recordInward(
                companyId: $companyId,
                branchId: (int) $data['branch_id'],
                godownId: (int) $data['godown_id'],
                itemId: (int) $data['item_id'],
                qty: $data['qty'],
                unitCostMinor: (int) $data['unit_cost_minor'],
                movementDate: $data['movement_date'],
                unitId: isset($data['unit_id']) ? (int) $data['unit_id'] : null,
                batchNo: $data['batch_no'] ?? null,
                expiryDate: $data['expiry_date'] ?? null,
                serialNos: $data['serial_nos'] ?? [],
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $mov], 201);
    }

    public function stockTransfer(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer'],
            'from_godown_id' => ['required', 'integer'],
            'to_godown_id' => ['required', 'integer'],
            'qty' => ['required'],
            'transfer_date' => ['required', 'date_format:Y-m-d'],
            'batch_no' => ['nullable', 'string'],
        ]);

        try {
            $res = $inv->transferStock(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['item_id'],
                (int) $data['from_godown_id'],
                (int) $data['to_godown_id'],
                $data['qty'],
                $data['transfer_date'],
                batchNo: $data['batch_no'] ?? null,
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $res]);
    }

    public function stockSummary(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        $gid = $request->query('godown_id') !== null ? (int) $request->query('godown_id') : null;

        return response()->json(['data' => $inv->getStockSummary($companyId, $gid)]);
    }

    public function stockAgeing(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        return response()->json(['data' => $inv->getStockAgeing($companyId, $request->query('as_of_date'))]);
    }

    public function batchExpiryAlerts(Request $request, int $companyId, InventoryService $inv): JsonResponse
    {
        return response()->json([
            'data' => $inv->getBatchExpiryAlerts(
                $companyId,
                $request->query('as_of_date'),
                (int) $request->query('within_days', 30),
            ),
        ]);
    }

    public function reorderAlerts(int $companyId, InventoryService $inv): JsonResponse
    {
        return response()->json(['data' => $inv->getReorderAlerts($companyId)]);
    }

    public function createBom(Request $request, int $companyId, ManufacturingAndJobWorkService $mfg): JsonResponse
    {
        $data = $request->validate([
            'finished_item_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:150'],
            'output_qty' => ['nullable'],
            'overhead_cost_minor' => ['nullable', 'integer', 'min:0'],
            'components' => ['required', 'array', 'min:1'],
        ]);

        return response()->json([
            'data' => $mfg->createBom(
                $companyId,
                (int) $data['finished_item_id'],
                $data['code'],
                $data['name'],
                $data['output_qty'] ?? '1',
                (int) ($data['overhead_cost_minor'] ?? 0),
                $data['components'],
            ),
        ], 201);
    }

    public function runProduction(Request $request, int $companyId, int $bomId, ManufacturingAndJobWorkService $mfg): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'raw_godown_id' => ['required', 'integer'],
            'finished_godown_id' => ['required', 'integer'],
            'batches_multiplier' => ['required'],
            'production_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $res = $mfg->executeProductionRun(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                $bomId,
                (int) $data['raw_godown_id'],
                (int) $data['finished_godown_id'],
                $data['batches_multiplier'],
                $data['production_date'],
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $res], 201);
    }

    public function openPosSession(Request $request, int $companyId, PricingAndPosService $pos): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'godown_id' => ['required', 'integer'],
            'counter_code' => ['required', 'string', 'max:32'],
            'cashier_name' => ['required', 'string', 'max:100'],
            'opening_cash_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'data' => $pos->openSession(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                (int) $data['godown_id'],
                $data['counter_code'],
                $data['cashier_name'],
                (int) ($data['opening_cash_minor'] ?? 0),
            ),
        ], 201);
    }

    public function createPosBill(Request $request, int $companyId, int $sessionId, PricingAndPosService $pos): JsonResponse
    {
        $data = $request->validate([
            'bill_date' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1'],
            'payments' => ['required', 'array', 'min:1'],
            'party_id' => ['nullable', 'integer'],
            'price_list_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'offline_bill_no' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $inv = $pos->createPosBill(
                $companyId,
                $sessionId,
                $data['bill_date'],
                $data['items'],
                $data['payments'],
                isset($data['party_id']) ? (int) $data['party_id'] : null,
                isset($data['price_list_id']) ? (int) $data['price_list_id'] : null,
                actor: $this->actorEmail($request),
                idempotencyKey: $data['idempotency_key'] ?? $request->header('Idempotency-Key'),
                offlineBillNo: $data['offline_bill_no'] ?? null,
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $inv], 201);
    }

    public function syncOfflinePosBills(Request $request, int $companyId, PricingAndPosService $pos): JsonResponse
    {
        $data = $request->validate([
            'bills' => ['required', 'array', 'min:1'],
            'bills.*.idempotency_key' => ['required', 'string', 'max:100'],
            'bills.*.pos_session_id' => ['required', 'integer'],
            'bills.*.bill_date' => ['required', 'date_format:Y-m-d'],
            'bills.*.items' => ['required', 'array', 'min:1'],
            'bills.*.payments' => ['required', 'array', 'min:1'],
            'bills.*.party_id' => ['nullable', 'integer'],
            'bills.*.price_list_id' => ['nullable', 'integer'],
            'bills.*.offline_bill_no' => ['nullable', 'string', 'max:64'],
        ]);

        try {
            $res = $pos->syncOfflinePosBills($companyId, $data['bills'], $this->actorEmail($request));
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $res], 201);
    }

    public function closePosSession(Request $request, int $companyId, int $sessionId, PricingAndPosService $pos): JsonResponse
    {
        $data = $request->validate(['counted_cash_minor' => ['required', 'integer', 'min:0']]);

        return response()->json([
            'data' => $pos->closeSession($companyId, $sessionId, (int) $data['counted_cash_minor']),
        ]);
    }
}
