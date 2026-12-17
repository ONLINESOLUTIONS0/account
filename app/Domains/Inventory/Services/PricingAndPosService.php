<?php

declare(strict_types=1);

namespace App\Domains\Inventory\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Models\Item;
use App\Domains\Inventory\Models\PosInvoice;
use App\Domains\Inventory\Models\PosSession;
use App\Domains\Inventory\Models\PriceList;
use App\Domains\Inventory\Models\PriceListItem;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Services\CommercialPipelineService;
use Illuminate\Support\Facades\DB;

/**
 * Handles Multi-Tier Price Lists (Retail/Wholesale/Dealer) and Retail POS Sessions,
 * Split Tender Checkout (Cash/UPI/Card), Stock Deduction, Order Receiving, and Thermal Receipt Generation.
 */
final class PricingAndPosService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly LedgerService $ledger,
        private readonly CommercialPipelineService $pipeline,
    ) {}

    /**
     * @param list<array{item_id:int, min_qty?:string|int, unit_price_minor:int, discount_bps?:int}> $entries
     */
    public function createPriceList(
        int $companyId,
        string $code,
        string $name,
        string $tier = 'RETAIL',
        ?string $effectiveFrom = null,
        ?string $effectiveTo = null,
        array $entries = [],
    ): PriceList {
        return DB::transaction(function () use (
            $companyId, $code, $name, $tier, $effectiveFrom, $effectiveTo, $entries
        ): PriceList {
            $cleanTier = strtoupper(trim($tier));
            if (! in_array($cleanTier, ['RETAIL', 'WHOLESALE', 'DEALER', 'CUSTOM'], true)) {
                throw new AccountingValidationException("Invalid price list tier: {$tier}");
            }

            $pl = PriceList::query()->create([
                'company_id' => $companyId,
                'code' => strtoupper(trim($code)),
                'name' => trim($name),
                'tier' => $cleanTier,
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
                'is_active' => true,
            ]);

            foreach ($entries as $e) {
                $itemId = (int) $e['item_id'];
                Item::query()->where('company_id', $companyId)->findOrFail($itemId);

                PriceListItem::query()->create([
                    'price_list_id' => $pl->id,
                    'item_id' => $itemId,
                    'min_qty' => bcadd((string) ($e['min_qty'] ?? 1), '0', 6),
                    'unit_price_minor' => (int) $e['unit_price_minor'],
                    'discount_bps' => (int) ($e['discount_bps'] ?? 0),
                ]);
            }

            return $pl->fresh('items');
        });
    }

    /**
     * Resolve effective unit price & discount slab for an item + quantity + price list tier.
     *
     * @return array{unit_price_minor: int, discount_bps: int, source: string}
     */
    public function resolveItemPrice(
        int $companyId,
        int $itemId,
        string|int $qty,
        ?int $priceListId = null,
        ?string $asOfDate = null,
    ): array {
        $item = Item::query()->where('company_id', $companyId)->findOrFail($itemId);
        $asOf = $asOfDate ?? date('Y-m-d');
        $qtyStr = bcadd((string) $qty, '0', 6);

        if ($priceListId !== null) {
            $pl = PriceList::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $asOf))
                ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $asOf))
                ->find($priceListId);

            if ($pl) {
                $slab = PriceListItem::query()
                    ->where('price_list_id', $pl->id)
                    ->where('item_id', $itemId)
                    ->where('min_qty', '<=', $qtyStr)
                    ->orderByDesc('min_qty')
                    ->first();

                if ($slab) {
                    return [
                        'unit_price_minor' => $slab->unit_price_minor,
                        'discount_bps' => $slab->discount_bps,
                        'source' => "PRICE_LIST:{$pl->code}",
                    ];
                }
            }
        }

        return [
            'unit_price_minor' => $item->selling_price_minor,
            'discount_bps' => 0,
            'source' => 'ITEM_DEFAULT',
        ];
    }

    public function openSession(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $godownId,
        string $counterCode,
        string $cashierName,
        int $openingCashMinor = 0,
    ): PosSession {
        Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
        FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        Godown::query()->where('company_id', $companyId)->findOrFail($godownId);

        return PosSession::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $financialYearId,
            'godown_id' => $godownId,
            'counter_code' => strtoupper(trim($counterCode)),
            'cashier_name' => trim($cashierName),
            'opening_cash_minor' => $openingCashMinor,
            'expected_cash_minor' => $openingCashMinor,
            'status' => 'OPEN',
        ]);
    }

    /**
     * Fast Retail POS checkout with Split Tender (CASH/UPI/CARD), FIFO/AVCO stock deduction,
     * atomic SALES GL posting, and 80mm thermal receipt payload.
     *
     * @param list<array{item_id:int, quantity:string|int, unit_price_minor?:int, tax_inclusive?:bool, batch_no?:string|null}> $items
     * @param list<array{method:string, amount_minor:int, ref?:string|null}> $payments
     */
    public function createPosBill(
        int $companyId,
        int $sessionId,
        string $billDate,
        array $items,
        array $payments,
        ?int $partyId = null,
        ?int $priceListId = null,
        string $actor = 'pos_cashier',
        ?string $idempotencyKey = null,
        ?string $offlineBillNo = null,
        ?string $serviceMode = null,
        ?string $orderReference = null,
    ): PosInvoice {
        if ($items === [] || $payments === []) {
            throw new AccountingValidationException('POS bill requires items and payment tender lines.');
        }

        $cleanKey = $idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;
        $cleanServiceMode = $serviceMode !== null && trim($serviceMode) !== '' ? strtoupper(trim($serviceMode)) : null;
        $cleanOrderRef = $orderReference !== null && trim($orderReference) !== '' ? mb_substr(trim($orderReference), 0, 80) : null;

        return DB::transaction(function () use (
            $companyId, $sessionId, $billDate, $items, $payments, $partyId, $priceListId, $actor, $cleanKey, $offlineBillNo, $cleanServiceMode, $cleanOrderRef
        ): PosInvoice {
            if ($cleanKey !== null) {
                $existing = PosInvoice::query()
                    ->where('company_id', $companyId)
                    ->where('idempotency_key', $cleanKey)
                    ->first();
                if ($existing) {
                    return $existing;
                }
            }

            $session = PosSession::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($sessionId);

            if ($session->status !== 'OPEN') {
                throw new AccountingValidationException("POS session {$session->id} is CLOSED.");
            }

            $company = Company::query()->findOrFail($companyId);
            $taxableSum = $cgstSum = $sgstSum = $discountSum = 0;
            $receiptLines = [];

            foreach ($items as $row) {
                $item = Item::query()->where('company_id', $companyId)->findOrFail((int) $row['item_id']);
                $qty = bcadd((string) $row['quantity'], '0', 6);
                $priceInfo = $this->resolveItemPrice($companyId, $item->id, $qty, $priceListId, $billDate);
                $unitPrice = isset($row['unit_price_minor']) ? (int) $row['unit_price_minor'] : $priceInfo['unit_price_minor'];
                $gross = (int) round((float) bcmul($qty, (string) $unitPrice, 4));
                $effDiscBps = isset($row['discount_bps'])
                    ? max(0, min(10000, (int) $row['discount_bps']))
                    : $priceInfo['discount_bps'];
                $disc = isset($row['discount_minor']) && (int) $row['discount_minor'] >= 0
                    ? min($gross, (int) $row['discount_minor'])
                    : ($effDiscBps > 0 ? min($gross, (int) round(($gross * $effDiscBps) / 10000)) : 0);
                $discountSum += $disc;
                $net = max(0, $gross - $disc);

                $taxInclusive = (bool) ($row['tax_inclusive'] ?? true);
                if ($taxInclusive && $item->gst_rate_bps > 0) {
                    $taxable = (int) round(($net * 10000) / (10000 + $item->gst_rate_bps));
                    $gstTotal = $net - $taxable;
                } else {
                    $taxable = $net;
                    $gstTotal = (int) round(($taxable * $item->gst_rate_bps) / 10000);
                }

                $cgst = intdiv($gstTotal, 2);
                $sgst = $gstTotal - $cgst;
                $taxableSum += $taxable;
                $cgstSum += $cgst;
                $sgstSum += $sgst;

                $outward = $this->inventory->recordOutward(
                    companyId: $companyId,
                    branchId: $session->branch_id,
                    godownId: $session->godown_id,
                    itemId: $item->id,
                    qty: $qty,
                    movementDate: $billDate,
                    movementType: 'POS_OUT',
                    batchNo: $row['batch_no'] ?? null,
                    notes: "POS Counter {$session->counter_code}",
                );

                $receiptLines[] = [
                    'item_id' => $item->id,
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'qty' => $qty,
                    'unit_price_minor' => $unitPrice,
                    'discount_bps' => $effDiscBps,
                    'discount_minor' => $disc,
                    'gst_rate_bps' => $item->gst_rate_bps,
                    'taxable_minor' => $taxable,
                    'cgst_minor' => $cgst,
                    'sgst_minor' => $sgst,
                    'cost_unit_minor' => $outward['unit_cost_minor'],
                    'line_total_minor' => $taxable + $cgst + $sgst,
                ];
            }

            $grandTotal = $taxableSum + $cgstSum + $sgstSum;
            $cashTender = $upiTender = $cardTender = 0;

            foreach ($payments as $p) {
                $method = strtoupper(trim($p['method']));
                $amt = (int) $p['amount_minor'];
                if ($amt <= 0) {
                    throw new AccountingValidationException('Payment tender amount must be > 0.');
                }
                match ($method) {
                    'CASH' => $cashTender += $amt,
                    'UPI' => $upiTender += $amt,
                    'CARD' => $cardTender += $amt,
                    default => throw new AccountingValidationException("Unsupported POS payment method: {$method}"),
                };
            }

            if (($cashTender + $upiTender + $cardTender) !== $grandTotal) {
                throw new AccountingValidationException(
                    "Split tender sum (".($cashTender + $upiTender + $cardTender).") must equal POS total ({$grandTotal})."
                );
            }

            $sysAcc = Account::query()
                ->where('company_id', $companyId)
                ->whereIn('code', ['1001', '1002', '2001', '2002', '4001'])
                ->pluck('id', 'code');

            $voucherLines = [];
            if ($cashTender > 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['1001'], 'DR', $cashTender, lineNarration: 'POS Cash');
            }
            if (($upiTender + $cardTender) > 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['1002'], 'DR', $upiTender + $cardTender, lineNarration: 'POS UPI/Card');
            }
            $voucherLines[] = new VoucherLineData((int) $sysAcc['4001'], 'CR', $taxableSum, lineNarration: 'POS Retail Sales');
            if ($cgstSum > 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['2001'], 'CR', $cgstSum, lineNarration: 'POS CGST Output');
            }
            if ($sgstSum > 0) {
                $voucherLines[] = new VoucherLineData((int) $sysAcc['2002'], 'CR', $sgstSum, lineNarration: 'POS SGST Output');
            }

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $session->branch_id,
                financialYearId: $session->financial_year_id,
                voucherType: 'SALES',
                voucherDate: $billDate,
                lines: $voucherLines,
                narration: "POS Sale Counter {$session->counter_code}",
                actor: $actor,
            );

            $receiptNo = "POS/{$session->counter_code}/".str_pad((string) $voucher->id, 5, '0', STR_PAD_LEFT);
            $thermal = [
                'width_mm' => 80,
                'store_name' => $company->name,
                'business_category' => $company->resolvedBusinessCategory(),
                'receipt_no' => $receiptNo,
                'date' => $billDate,
                'counter' => $session->counter_code,
                'cashier' => $session->cashier_name,
                'service_mode' => $cleanServiceMode,
                'order_reference' => $cleanOrderRef,
                'items' => $receiptLines,
                'discount_minor' => $discountSum,
                'taxable_minor' => $taxableSum,
                'cgst_minor' => $cgstSum,
                'sgst_minor' => $sgstSum,
                'grand_total_minor' => $grandTotal,
                'payments' => $payments,
            ];

            $posInvoice = PosInvoice::query()->create([
                'company_id' => $companyId,
                'pos_session_id' => $session->id,
                'party_id' => $partyId,
                'price_list_id' => $priceListId,
                'voucher_id' => $voucher->id,
                'receipt_no' => $receiptNo,
                'idempotency_key' => $cleanKey,
                'offline_bill_no' => $offlineBillNo ? trim($offlineBillNo) : null,
                'bill_date' => $billDate,
                'service_mode' => $cleanServiceMode,
                'order_reference' => $cleanOrderRef,
                'discount_minor' => $discountSum,
                'taxable_minor' => $taxableSum,
                'cgst_minor' => $cgstSum,
                'sgst_minor' => $sgstSum,
                'grand_total_minor' => $grandTotal,
                'status' => 'COMPLETED',
                'payments_json' => $payments,
                'thermal_payload_json' => $thermal,
            ]);

            $session->cash_sales_minor += $cashTender;
            $session->upi_sales_minor += $upiTender;
            $session->card_sales_minor += $cardTender;
            $session->expected_cash_minor += $cashTender;
            $session->save();

            return $posInvoice;
        });
    }

    public function closeSession(int $companyId, int $sessionId, int $countedCashMinor): PosSession
    {
        return DB::transaction(function () use ($companyId, $sessionId, $countedCashMinor): PosSession {
            $session = PosSession::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($sessionId);

            if ($session->status !== 'OPEN') {
                throw new AccountingValidationException('POS session is already closed.');
            }

            $session->counted_cash_minor = $countedCashMinor;
            $session->cash_variance_minor = $countedCashMinor - $session->expected_cash_minor;
            $session->status = 'CLOSED';
            $session->closed_at = now();
            $session->save();

            return $session->fresh();
        });
    }

    /**
     * Record a Paid-In float top-up or Safe Drop cash removal on an open POS shift.
     */
    public function adjustDrawerCash(
        int $companyId,
        int $sessionId,
        string $direction,
        int $amountMinor,
        string $reason = 'Counter Cash Adjustment',
        string $actor = 'pos_cashier',
    ): PosSession {
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('Drawer cash adjustment amount must be > 0.');
        }

        $dir = strtoupper(trim($direction));
        if (! in_array($dir, ['IN', 'OUT'], true)) {
            throw new AccountingValidationException("Direction must be IN or OUT (got {$direction}).");
        }

        return DB::transaction(function () use ($companyId, $sessionId, $dir, $amountMinor): PosSession {
            $session = PosSession::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($sessionId);

            if ($session->status !== 'OPEN') {
                throw new AccountingValidationException("POS session {$session->counter_code} is CLOSED.");
            }

            if ($dir === 'OUT') {
                if ($amountMinor > $session->expected_cash_minor) {
                    throw new AccountingValidationException('Drawer drop exceeds current expected cash balance.');
                }
                $session->cash_out_minor += $amountMinor;
                $session->expected_cash_minor -= $amountMinor;
            } else {
                $session->cash_in_minor += $amountMinor;
                $session->expected_cash_minor += $amountMinor;
            }

            $session->save();

            return $session->fresh();
        });
    }

    /**
     * Process a full POS receipt return: reverses the GL voucher, restores godown inventory,
     * and adjusts open session tender totals cleanly.
     */
    public function returnPosBill(
        int $companyId,
        int $posInvoiceId,
        string $returnDate,
        string $reason = 'Customer Return at POS',
        string $actor = 'pos_cashier',
    ): PosInvoice {
        return DB::transaction(function () use ($companyId, $posInvoiceId, $returnDate, $reason, $actor): PosInvoice {
            $invoice = PosInvoice::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($posInvoiceId);

            if ($invoice->status === 'RETURNED') {
                throw new AccountingValidationException("POS receipt {$invoice->receipt_no} has already been returned.");
            }

            $session = PosSession::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($invoice->pos_session_id);

            $revRes = $this->ledger->reverseVoucher(
                companyId: $companyId,
                voucherId: $invoice->voucher_id,
                reversalDate: $returnDate,
                reason: "POS Return {$invoice->receipt_no}: {$reason}",
                actor: $actor,
            );
            $reversalVoucherId = $revRes['reversal_voucher']->id;

            foreach (($invoice->thermal_payload_json['items'] ?? []) as $line) {
                $itemId = ! empty($line['item_id'])
                    ? (int) $line['item_id']
                    : (int) Item::query()->where('company_id', $companyId)->where('sku', (string) ($line['sku'] ?? ''))->value('id');
                if ($itemId <= 0) {
                    continue;
                }
                $item = Item::query()->where('company_id', $companyId)->with('bundleComponents')->find($itemId);
                if (! $item || $item->item_type === 'SERVICE') {
                    continue;
                }

                $qty = (string) ($line['qty'] ?? '1');
                if ($item->item_type === 'BUNDLE') {
                    foreach ($item->bundleComponents as $comp) {
                        $compQty = bcmul(bcadd($qty, '0', 6), (string) $comp->quantity, 6);
                        $compItem = Item::query()->where('company_id', $companyId)->find($comp->component_item_id);
                        if ($compItem && $compItem->item_type !== 'SERVICE') {
                            $this->inventory->recordInward(
                                companyId: $companyId,
                                branchId: $session->branch_id,
                                godownId: $session->godown_id,
                                itemId: $compItem->id,
                                qty: $compQty,
                                unitCostMinor: $compItem->standard_cost_minor,
                                movementDate: $returnDate,
                                movementType: 'RETURN_IN',
                                referenceType: 'POS_RETURN',
                                referenceId: $invoice->id,
                                voucherId: $reversalVoucherId,
                                notes: "POS Bundle Return {$invoice->receipt_no}",
                            );
                        }
                    }
                    continue;
                }

                $costMinor = isset($line['cost_unit_minor']) && (int) $line['cost_unit_minor'] > 0
                    ? (int) $line['cost_unit_minor']
                    : $item->standard_cost_minor;

                $this->inventory->recordInward(
                    companyId: $companyId,
                    branchId: $session->branch_id,
                    godownId: $session->godown_id,
                    itemId: $item->id,
                    qty: $qty,
                    unitCostMinor: $costMinor,
                    movementDate: $returnDate,
                    movementType: 'RETURN_IN',
                    referenceType: 'POS_RETURN',
                    referenceId: $invoice->id,
                    voucherId: $reversalVoucherId,
                    notes: "POS Return {$invoice->receipt_no}",
                );
            }

            if ($session->status === 'OPEN') {
                foreach ($invoice->payments_json ?? [] as $p) {
                    $method = strtoupper((string) ($p['method'] ?? ''));
                    $amt = (int) ($p['amount_minor'] ?? 0);
                    if ($method === 'CASH') {
                        $session->cash_sales_minor = max(0, $session->cash_sales_minor - $amt);
                        $session->expected_cash_minor = max(0, $session->expected_cash_minor - $amt);
                    } elseif ($method === 'UPI') {
                        $session->upi_sales_minor = max(0, $session->upi_sales_minor - $amt);
                    } elseif ($method === 'CARD') {
                        $session->card_sales_minor = max(0, $session->card_sales_minor - $amt);
                    }
                }
                $session->save();
            }

            $invoice->status = 'RETURNED';
            $invoice->return_voucher_id = $reversalVoucherId;
            $invoice->returned_at = now();
            $invoice->return_reason = mb_substr(trim($reason), 0, 255);
            $invoice->save();

            return $invoice->fresh();
        });
    }

    /**
     * Synchronize queued offline POS bills idempotently via idempotency_key.
     *
     * @param list<array<string, mixed>> $queuedBills
     * @return array{synced_count:int, skipped_or_deduped_count:int, invoices:list<PosInvoice>}
     */
    public function syncOfflinePosBills(int $companyId, array $queuedBills, string $actor = 'pos_cashier'): array
    {
        $synced = [];
        $deduped = 0;

        foreach ($queuedBills as $bill) {
            $key = trim((string) ($bill['idempotency_key'] ?? ''));
            if ($key === '') {
                throw new AccountingValidationException('Each offline POS bill must include an idempotency_key.');
            }

            $existing = PosInvoice::query()
                ->where('company_id', $companyId)
                ->where('idempotency_key', $key)
                ->first();
            if ($existing) {
                $deduped++;
                $synced[] = $existing;
                continue;
            }

            $synced[] = $this->createPosBill(
                companyId: $companyId,
                sessionId: (int) $bill['pos_session_id'],
                billDate: (string) $bill['bill_date'],
                items: $bill['items'],
                payments: $bill['payments'],
                partyId: isset($bill['party_id']) ? (int) $bill['party_id'] : null,
                priceListId: isset($bill['price_list_id']) ? (int) $bill['price_list_id'] : null,
                actor: $actor,
                idempotencyKey: $key,
                offlineBillNo: isset($bill['offline_bill_no']) ? (string) $bill['offline_bill_no'] : null,
                serviceMode: isset($bill['service_mode']) ? (string) $bill['service_mode'] : null,
                orderReference: isset($bill['order_reference']) ? (string) $bill['order_reference'] : null,
            );
        }

        return [
            'synced_count' => count($synced) - $deduped,
            'skipped_or_deduped_count' => $deduped,
            'invoices' => $synced,
        ];
    }

    /**
     * Counter Purchase Order Receive / Direct Stock Inward for Salesperson POS:
     * converts an OPEN/PARTIALLY_CONVERTED PURCHASE_ORDER into a GRN (when selected)
     * and atomically records physical stock inward so items become sellable immediately.
     *
     * @param list<array{
     *   source_line_id?:int|null,
     *   item_id?:int|null,
     *   quantity:string|int,
     *   batch_no?:string|null,
     *   expiry_date?:string|null,
     *   serial_nos?:list<string>
     * }> $lines
     * @return array{grn:CommercialDocument|null, po:CommercialDocument|null, received_lines:int}
     */
    public function receivePurchaseOrderAtPos(
        int $companyId,
        int $sessionId,
        ?int $purchaseOrderId,
        int $godownId,
        string $receiveDate,
        array $lines,
        ?int $supplierId = null,
        ?string $challanNo = null,
        string $actor = 'pos_cashier',
    ): array {
        if ($lines === []) {
            throw new AccountingValidationException('At least one received line quantity is required.');
        }

        return DB::transaction(function () use (
            $companyId, $sessionId, $purchaseOrderId, $godownId, $receiveDate, $lines, $supplierId, $challanNo, $actor
        ): array {
            $session = PosSession::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($sessionId);

            if ($session->status !== 'OPEN') {
                throw new AccountingValidationException("POS session {$session->counter_code} is CLOSED. Open a shift before receiving stock.");
            }

            Godown::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->findOrFail($godownId);

            $cleanChallan = $challanNo !== null && trim($challanNo) !== '' ? trim($challanNo) : null;
            $grn = null;
            $po = null;
            $receivedCount = 0;

            if ($purchaseOrderId !== null) {
                $po = CommercialDocument::query()
                    ->where('company_id', $companyId)
                    ->where('doc_type', 'PURCHASE_ORDER')
                    ->with('lines')
                    ->lockForUpdate()
                    ->findOrFail($purchaseOrderId);

                if (! in_array($po->status, ['OPEN', 'PARTIALLY_CONVERTED'], true)) {
                    throw new AccountingValidationException("Purchase Order {$po->doc_no} is already {$po->status}.");
                }

                $poLinesById = $po->lines->keyBy('id');
                $lineQuantities = [];
                $metaBySourceLine = [];

                foreach ($lines as $row) {
                    $srcLineId = isset($row['source_line_id']) ? (int) $row['source_line_id'] : 0;
                    $qty = bcadd((string) $row['quantity'], '0', 6);
                    if ($srcLineId <= 0 || bccomp($qty, '0', 6) <= 0) {
                        continue;
                    }
                    $srcLine = $poLinesById->get($srcLineId);
                    if (! $srcLine) {
                        throw new AccountingValidationException("Line #{$srcLineId} does not belong to Purchase Order {$po->doc_no}.");
                    }
                    $lineQuantities[$srcLineId] = $qty;
                    $metaBySourceLine[$srcLineId] = [
                        'batch_no' => ! empty($row['batch_no']) ? trim((string) $row['batch_no']) : null,
                        'expiry_date' => ! empty($row['expiry_date']) ? trim((string) $row['expiry_date']) : null,
                        'serial_nos' => array_values(array_filter(array_map('strval', $row['serial_nos'] ?? []), fn (string $s): bool => trim($s) !== '')),
                    ];
                }

                if ($lineQuantities === []) {
                    throw new AccountingValidationException('Enter a positive received quantity for at least one Purchase Order item.');
                }

                $grn = $this->pipeline->convertDocument(
                    companyId: $companyId,
                    sourceDocumentId: $po->id,
                    targetDocType: 'GRN',
                    docDate: $receiveDate,
                    lineQuantities: $lineQuantities,
                    postImmediately: false,
                    actor: $actor,
                );

                foreach ($lineQuantities as $srcLineId => $qty) {
                    $srcLine = $poLinesById->get($srcLineId);
                    if (! $srcLine || ! $srcLine->item_id) {
                        continue;
                    }
                    $item = Item::query()->where('company_id', $companyId)->findOrFail((int) $srcLine->item_id);
                    $unitCostMinor = (int) $srcLine->unit_price_minor > 0
                        ? (int) $srcLine->unit_price_minor
                        : (int) $item->standard_cost_minor;
                    $meta = $metaBySourceLine[$srcLineId];
                    $note = "POS GRN {$grn->doc_no} (PO {$po->doc_no})";
                    if ($cleanChallan !== null) {
                        $note .= " | Challan: {$cleanChallan}";
                    }

                    $this->inventory->recordInward(
                        companyId: $companyId,
                        branchId: $session->branch_id,
                        godownId: $godownId,
                        itemId: $item->id,
                        qty: $qty,
                        unitCostMinor: $unitCostMinor,
                        movementDate: $receiveDate,
                        movementType: 'PURCHASE_IN',
                        unitId: $srcLine->unit_id ? (int) $srcLine->unit_id : $item->base_unit_id,
                        batchNo: $meta['batch_no'],
                        expiryDate: $meta['expiry_date'],
                        serialNos: $meta['serial_nos'],
                        referenceType: 'COMMERCIAL_DOC',
                        referenceId: $grn->id,
                        notes: $note,
                    );
                    $receivedCount++;
                }

                return [
                    'grn' => $grn->fresh('lines'),
                    'po' => $po->fresh(),
                    'received_lines' => $receivedCount,
                ];
            }

            // Direct Stock Inward at POS Counter (when goods arrive without a prior PO)
            $vendorName = $supplierId
                ? (Party::query()->where('company_id', $companyId)->findOrFail($supplierId)->name)
                : null;

            foreach ($lines as $row) {
                $itemId = isset($row['item_id']) ? (int) $row['item_id'] : 0;
                $qty = bcadd((string) $row['quantity'], '0', 6);
                if ($itemId <= 0 || bccomp($qty, '0', 6) <= 0) {
                    continue;
                }

                $item = Item::query()->where('company_id', $companyId)->findOrFail($itemId);
                $note = "POS Direct Stock Receive ({$session->counter_code})";
                if ($vendorName !== null) {
                    $note .= " | Supplier: {$vendorName}";
                }
                if ($cleanChallan !== null) {
                    $note .= " | Ref: {$cleanChallan}";
                }

                $this->inventory->recordInward(
                    companyId: $companyId,
                    branchId: $session->branch_id,
                    godownId: $godownId,
                    itemId: $item->id,
                    qty: $qty,
                    unitCostMinor: (int) $item->standard_cost_minor,
                    movementDate: $receiveDate,
                    movementType: 'PURCHASE_IN',
                    unitId: $item->base_unit_id,
                    batchNo: ! empty($row['batch_no']) ? trim((string) $row['batch_no']) : null,
                    expiryDate: ! empty($row['expiry_date']) ? trim((string) $row['expiry_date']) : null,
                    serialNos: array_values(array_filter(array_map('strval', $row['serial_nos'] ?? []), fn (string $s): bool => trim($s) !== '')),
                    referenceType: 'POS_RECEIVE',
                    referenceId: $session->id,
                    notes: $note,
                );
                $receivedCount++;
            }

            if ($receivedCount === 0) {
                throw new AccountingValidationException('Enter at least one item and positive quantity to receive.');
            }

            return [
                'grn' => null,
                'po' => null,
                'received_lines' => $receivedCount,
            ];
        });
    }
}
