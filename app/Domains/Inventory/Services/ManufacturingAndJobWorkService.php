<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Inventory\Models\Bom;
use App\Domains\Inventory\Models\BomComponent;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\JobWorkMaterial;
use App\Domains\Inventory\Models\JobWorkOrder;
use App\Domains\Parties\Models\Party;
use Illuminate\Support\Facades\DB;

/**
 * Handles Bill of Materials (BOM), Manufacturing Production Journals,
 * and Job Work In/Out Challan Material Reconciliation.
 */
final class ManufacturingAndJobWorkService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * @param list<array{component_item_id:int, qty_required:string|int, scrap_pct_bps?:int, is_byproduct?:bool, byproduct_credit_minor?:int}> $components
     */
    public function createBom(
        int $companyId,
        int $finishedItemId,
        string $code,
        string $name,
        string|int $outputQty = '1',
        int $overheadCostMinor = 0,
        array $components = [],
    ): Bom {
        if ($components === []) {
            throw new AccountingValidationException('BOM must define at least 1 raw material component.');
        }

        return DB::transaction(function () use (
            $companyId, $finishedItemId, $code, $name, $outputQty, $overheadCostMinor, $components
        ): Bom {
            Item::query()->where('company_id', $companyId)->findOrFail($finishedItemId);

            $bom = Bom::query()->create([
                'company_id' => $companyId,
                'finished_item_id' => $finishedItemId,
                'code' => strtoupper(trim($code)),
                'name' => trim($name),
                'output_qty' => bcadd((string) $outputQty, '0', 6),
                'overhead_cost_minor' => $overheadCostMinor,
                'is_active' => true,
            ]);

            foreach ($components as $c) {
                Item::query()->where('company_id', $companyId)->findOrFail((int) $c['component_item_id']);
                BomComponent::query()->create([
                    'bom_id' => $bom->id,
                    'component_item_id' => (int) $c['component_item_id'],
                    'qty_required' => bcadd((string) $c['qty_required'], '0', 6),
                    'scrap_pct_bps' => (int) ($c['scrap_pct_bps'] ?? 0),
                    'is_byproduct' => (bool) ($c['is_byproduct'] ?? false),
                    'byproduct_credit_minor' => (int) ($c['byproduct_credit_minor'] ?? 0),
                ]);
            }

            return $bom->fresh(['finishedItem', 'components']);
        });
    }

    /**
     * Execute a manufacturing run: consume raw materials, apply overhead, produce finished goods lot,
     * and post a balanced MANUFACTURING journal voucher.
     *
     * @return array{produced_qty: string, total_production_cost_minor: int, unit_cost_minor: int, voucher_id: int}
     */
    public function executeProductionRun(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $bomId,
        int $rawGodownId,
        int $finishedGodownId,
        string|int $batchesMultiplier,
        string $productionDate,
        ?string $finishedBatchNo = null,
        ?string $finishedExpiryDate = null,
        string $actor = 'system',
    ): array {
        $mult = bcadd((string) $batchesMultiplier, '0', 6);
        if (bccomp($mult, '0', 6) <= 0) {
            throw new AccountingValidationException('batchesMultiplier must be > 0.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $bomId, $rawGodownId, $finishedGodownId,
            $mult, $productionDate, $finishedBatchNo, $finishedExpiryDate, $actor
        ): array {
            $bom = Bom::query()->where('company_id', $companyId)->with('components')->findOrFail($bomId);
            $rawCostMinor = 0;
            $byproductCredit = 0;

            foreach ($bom->components as $comp) {
                $baseReq = bcmul((string) $comp->qty_required, $mult, 6);
                if ($comp->is_byproduct) {
                    $byproductCredit += $this->roundHalfUpInt(bcmul((string) $comp->byproduct_credit_minor, $mult, 6));
                    $this->inventory->recordInward(
                        companyId: $companyId,
                        branchId: $branchId,
                        godownId: $finishedGodownId,
                        itemId: $comp->component_item_id,
                        qty: $baseReq,
                        unitCostMinor: $comp->byproduct_credit_minor > 0
                            ? $this->roundHalfUpInt(bcdiv((string) $comp->byproduct_credit_minor, (string) $comp->qty_required, 6))
                            : 0,
                        movementDate: $productionDate,
                        movementType: 'MFG_PRODUCE',
                        referenceType: 'BOM_RUN',
                        referenceId: $bom->id,
                        notes: "Byproduct from BOM {$bom->code}",
                    );
                    continue;
                }

                $scrapMultiplier = bcadd('1', bcdiv((string) $comp->scrap_pct_bps, '10000', 6), 6);
                $consumeQty = bcmul($baseReq, $scrapMultiplier, 6);
                $out = $this->inventory->recordOutward(
                    companyId: $companyId,
                    branchId: $branchId,
                    godownId: $rawGodownId,
                    itemId: $comp->component_item_id,
                    qty: $consumeQty,
                    movementDate: $productionDate,
                    movementType: 'MFG_CONSUME',
                    referenceType: 'BOM_RUN',
                    referenceId: $bom->id,
                    notes: "Consumed for BOM {$bom->code}",
                );
                $rawCostMinor += $out['total_cost_minor'];
            }

            $overheadMinor = $this->roundHalfUpInt(bcmul((string) $bom->overhead_cost_minor, $mult, 6));
            $producedQty = bcmul((string) $bom->output_qty, $mult, 6);
            $netTotalCost = max(0, $rawCostMinor + $overheadMinor - $byproductCredit);
            $unitCost = $this->roundHalfUpInt(bcdiv((string) $netTotalCost, $producedQty, 6));

            $mov = $this->inventory->recordInward(
                companyId: $companyId,
                branchId: $branchId,
                godownId: $finishedGodownId,
                itemId: $bom->finished_item_id,
                qty: $producedQty,
                unitCostMinor: $unitCost,
                movementDate: $productionDate,
                movementType: 'MFG_PRODUCE',
                batchNo: $finishedBatchNo,
                expiryDate: $finishedExpiryDate,
                referenceType: 'BOM_RUN',
                referenceId: $bom->id,
                notes: "Manufactured via BOM {$bom->code}",
            );

            $sysAcc = Account::query()->where('company_id', $companyId)->whereIn('code', ['1101', '5101'])->pluck('id', 'code');
            $voucherLines = [
                new VoucherLineData((int) $sysAcc['1101'], 'DR', max(1, $mov->total_cost_minor + $byproductCredit), lineNarration: "Finished & Byproducts ({$bom->code})"),
            ];
            if ($rawCostMinor > 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['1101'], 'CR', $rawCostMinor, lineNarration: 'Raw materials consumed');
            }
            $remCredit = max(1, $mov->total_cost_minor + $byproductCredit) - $rawCostMinor;
            if ($remCredit > 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['5101'], 'CR', $remCredit, lineNarration: 'Manufacturing overhead absorption');
            } elseif ($remCredit < 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['5101'], 'DR', abs($remCredit), lineNarration: 'Manufacturing rounding variance');
            }

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: 'MANUFACTURING',
                voucherDate: $productionDate,
                lines: $voucherLines,
                narration: "Production Run {$bom->code} (Qty {$producedQty})",
                actor: $actor,
            );

            return [
                'produced_qty' => $producedQty,
                'total_production_cost_minor' => $mov->total_cost_minor,
                'unit_cost_minor' => $unitCost,
                'voucher_id' => $voucher->id,
            ];
        });
    }

    /**
     * Issue raw materials outward to a subcontractor/job worker with GST Sec 143 tracking.
     *
     * @param list<array{item_id:int, qty:string|int}> $materials
     */
    public function issueForJobWork(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $partyId,
        int $godownId,
        int $finishedItemId,
        string|int $expectedFinishedQty,
        string $challanNo,
        string $challanDate,
        array $materials,
        int $laborChargeMinor = 0,
        ?string $expectedReturnDate = null,
    ): JobWorkOrder {
        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $partyId, $godownId,
            $finishedItemId, $expectedFinishedQty, $challanNo, $challanDate,
            $materials, $laborChargeMinor, $expectedReturnDate
        ): JobWorkOrder {
            Party::query()->where('company_id', $companyId)->findOrFail($partyId);
            Godown::query()->where('company_id', $companyId)->findOrFail($godownId);
            Item::query()->where('company_id', $companyId)->findOrFail($finishedItemId);

            $order = JobWorkOrder::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'party_id' => $partyId,
                'godown_id' => $godownId,
                'direction' => 'OUTWARD',
                'challan_no' => strtoupper(trim($challanNo)),
                'challan_date' => $challanDate,
                'expected_return_date' => $expectedReturnDate ?? date('Y-m-d', strtotime($challanDate.' +1 year')),
                'finished_item_id' => $finishedItemId,
                'expected_finished_qty' => bcadd((string) $expectedFinishedQty, '0', 6),
                'labor_charge_minor' => $laborChargeMinor,
                'status' => 'OPEN',
            ]);

            foreach ($materials as $m) {
                $out = $this->inventory->recordOutward(
                    companyId: $companyId,
                    branchId: $branchId,
                    godownId: $godownId,
                    itemId: (int) $m['item_id'],
                    qty: $m['qty'],
                    movementDate: $challanDate,
                    movementType: 'JOB_WORK_ISSUE',
                    referenceType: 'JOB_WORK',
                    referenceId: $order->id,
                    notes: "Issued via JW Challan {$order->challan_no}",
                );
                JobWorkMaterial::query()->create([
                    'job_work_order_id' => $order->id,
                    'item_id' => (int) $m['item_id'],
                    'issued_qty' => $out['base_qty'],
                    'issued_cost_minor' => $out['total_cost_minor'],
                ]);
            }

            return $order->fresh('materials');
        });
    }

    /**
     * Receive finished goods back from job worker, capitalizing material + labor cost.
     */
    public function receiveFromJobWork(
        int $companyId,
        int $orderId,
        string|int $receivedFinishedQty,
        string $receiptDate,
        int $laborChargeMinor = 0,
        string $actor = 'system',
    ): JobWorkOrder {
        return DB::transaction(function () use ($companyId, $orderId, $receivedFinishedQty, $receiptDate, $laborChargeMinor, $actor): JobWorkOrder {
            $order = JobWorkOrder::query()
                ->where('company_id', $companyId)
                ->with('materials')
                ->lockForUpdate()
                ->findOrFail($orderId);

            $recQty = bcadd((string) $receivedFinishedQty, '0', 6);
            if (bccomp($recQty, '0', 6) <= 0) {
                throw new AccountingValidationException('receivedFinishedQty must be > 0.');
            }

            $totalMatCost = 0;
            foreach ($order->materials as $m) {
                $totalMatCost += $m->issued_cost_minor;
                $m->consumed_qty = $m->issued_qty;
                $m->save();
            }

            $resolvedLabor = $laborChargeMinor > 0 ? $laborChargeMinor : $order->labor_charge_minor;
            $totalVal = $totalMatCost + $resolvedLabor;
            $unitCost = $this->roundHalfUpInt(bcdiv((string) $totalVal, $recQty, 6));

            $this->inventory->recordInward(
                companyId: $companyId,
                branchId: $order->branch_id,
                godownId: $order->godown_id,
                itemId: $order->finished_item_id,
                qty: $recQty,
                unitCostMinor: $unitCost,
                movementDate: $receiptDate,
                movementType: 'JOB_WORK_RECEIPT',
                referenceType: 'JOB_WORK',
                referenceId: $order->id,
                notes: "Received from JW {$order->challan_no}",
            );

            $order->received_finished_qty = bcadd((string) $order->received_finished_qty, $recQty, 6);
            $order->labor_charge_minor = $resolvedLabor;
            $order->status = bccomp((string) $order->received_finished_qty, (string) $order->expected_finished_qty, 6) >= 0
                ? 'CLOSED'
                : 'PARTIALLY_RETURNED';
            $order->save();

            return $order->fresh('materials');
        });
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
