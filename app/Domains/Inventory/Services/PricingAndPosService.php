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
use App\Domains\Organization\Models\Company;
use Illuminate\Support\Facades\DB;

/**
 * Handles Multi-Tier Price Lists (Retail/Wholesale/Dealer) and Retail POS Sessions,
 * Split Tender Checkout (Cash/UPI/Card), Stock Deduction, and Thermal Receipt Generation.
 */
final class PricingAndPosService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly LedgerService $ledger,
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
            $pl = PriceList::query()->create([
                'company_id' => $companyId,
                'code' => strtoupper(trim($code)),
                'name' => trim($name),
                'tier' => strtoupper(trim($tier)),
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
                'is_active' => true,
            ]);

            foreach ($entries as $e) {
                PriceListItem::query()->create([
                    'price_list_id' => $pl->id,
                    'item_id' => (int) $e['item_id'],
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
    ): PosInvoice {
        if ($items === [] || $payments === []) {
            throw new AccountingValidationException('POS bill requires items and payment tender lines.');
        }

        $cleanKey = $idempotencyKey !== null && trim($idempotencyKey) !== '' ? trim($idempotencyKey) : null;

        return DB::transaction(function () use (
            $companyId, $sessionId, $billDate, $items, $payments, $partyId, $priceListId, $actor, $cleanKey, $offlineBillNo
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
            $taxableSum = $cgstSum = $sgstSum = 0;
            $receiptLines = [];

            foreach ($items as $row) {
                $item = Item::query()->where('company_id', $companyId)->findOrFail((int) $row['item_id']);
                $qty = bcadd((string) $row['quantity'], '0', 6);
                $priceInfo = $this->resolveItemPrice($companyId, $item->id, $qty, $priceListId, $billDate);
                $unitPrice = (int) ($row['unit_price_minor'] ?? $priceInfo['unit_price_minor']);
                $gross = (int) round((float) bcmul($qty, (string) $unitPrice, 4));
                $disc = $priceInfo['discount_bps'] > 0
                    ? (int) round(($gross * $priceInfo['discount_bps']) / 10000)
                    : 0;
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

                $this->inventory->recordOutward(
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
                    'sku' => $item->sku,
                    'name' => $item->name,
                    'qty' => $qty,
                    'unit_price_minor' => $unitPrice,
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
                'receipt_no' => $receiptNo,
                'date' => $billDate,
                'counter' => $session->counter_code,
                'cashier' => $session->cashier_name,
                'items' => $receiptLines,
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
                'voucher_id' => $voucher->id,
                'receipt_no' => $receiptNo,
                'idempotency_key' => $cleanKey,
                'offline_bill_no' => $offlineBillNo ? trim($offlineBillNo) : null,
                'bill_date' => $billDate,
                'taxable_minor' => $taxableSum,
                'cgst_minor' => $cgstSum,
                'sgst_minor' => $sgstSum,
                'grand_total_minor' => $grandTotal,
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
            );
        }

        return [
            'synced_count' => count($synced) - $deduped,
            'skipped_or_deduped_count' => $deduped,
            'invoices' => $synced,
        ];
    }
}
