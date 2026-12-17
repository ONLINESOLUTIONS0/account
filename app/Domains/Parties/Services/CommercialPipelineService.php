<?php

declare(strict_types=1);

namespace App\Domains\Parties\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Banking\Models\CurrencyDefinition;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Parties\Exceptions\CreditLimitExceededException;
use App\Domains\Parties\Models\BillAllocation;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\CommercialDocumentLine;
use App\Domains\Parties\Models\DocumentSeries;
use App\Domains\Parties\Models\Party;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Orchestrates Quote -> SO -> Challan -> Tax Invoice -> Credit Note and
 * Purchase Req -> PO -> GRN -> Purchase Bill -> Debit Note pipelines with atomic GL posting.
 */
final class CommercialPipelineService
{
    public const SALES_DOCS = [
        'QUOTE', 'SALES_ORDER', 'DELIVERY_CHALLAN', 'TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY', 'CREDIT_NOTE',
    ];

    public const PURCHASE_DOCS = [
        'PURCHASE_REQ', 'PURCHASE_ORDER', 'GRN', 'PURCHASE_BILL', 'DEBIT_NOTE',
    ];

    public const POSTABLE_DOCS = [
        'TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY', 'CREDIT_NOTE', 'PURCHASE_BILL', 'DEBIT_NOTE',
    ];

    public const CONVERSION_MAP = [
        'QUOTE' => ['SALES_ORDER', 'TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'],
        'SALES_ORDER' => ['DELIVERY_CHALLAN', 'TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'],
        'DELIVERY_CHALLAN' => ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'],
        'TAX_INVOICE' => ['CREDIT_NOTE'],
        'PURCHASE_REQ' => ['PURCHASE_ORDER'],
        'PURCHASE_ORDER' => ['GRN', 'PURCHASE_BILL'],
        'GRN' => ['PURCHASE_BILL'],
        'PURCHASE_BILL' => ['DEBIT_NOTE'],
    ];

    private const DOC_PREFIXES = [
        'QUOTE' => 'QT',
        'SALES_ORDER' => 'SO',
        'DELIVERY_CHALLAN' => 'DC',
        'TAX_INVOICE' => 'INV',
        'EXPORT_INVOICE' => 'EXP',
        'BILL_OF_SUPPLY' => 'BOS',
        'CREDIT_NOTE' => 'CN',
        'PURCHASE_REQ' => 'PR',
        'PURCHASE_ORDER' => 'PO',
        'GRN' => 'GRN',
        'PURCHASE_BILL' => 'BILL',
        'DEBIT_NOTE' => 'DN',
    ];

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly CreditControlService $creditControl,
        private readonly AuditLogService $auditLog,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * @param list<array{
     *     account_id?:int|null,
     *     cost_centre_id?:int|null,
     *     item_code?:string|null,
     *     description:string,
     *     hsn_sac?:string|null,
     *     unit_name?:string,
     *     quantity:string|int,
     *     unit_price_minor:int,
     *     discount_bps?:int,
     *     discount_minor?:int|null,
     *     gst_rate_bps?:int,
     *     cess_minor?:int,
     *     source_line_id?:int|null
     * }> $lines
     */
    public function createDocument(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $partyId,
        string $docType,
        string $docDate,
        array $lines,
        ?string $dueDate = null,
        ?string $acceptanceDate = null,
        ?string $placeOfSupplyState = null,
        ?string $referenceNo = null,
        bool $isReverseCharge = false,
        bool $isTaxInclusive = false,
        bool $autoRoundOff = true,
        ?int $sourceDocumentId = null,
        ?string $salesmanCode = null,
        ?string $routeName = null,
        ?string $notes = null,
        bool $postImmediately = false,
        ?string $creditOverrideBy = null,
        ?string $currency = null,
        ?string $exchangeRate = null,
        string $actor = 'system',
    ): CommercialDocument {
        $type = strtoupper(trim($docType));
        $flow = match (true) {
            in_array($type, self::SALES_DOCS, true) => 'SALES',
            in_array($type, self::PURCHASE_DOCS, true) => 'PURCHASE',
            default => throw new AccountingValidationException("Unsupported doc_type: {$docType}"),
        };

        if ($lines === []) {
            throw new AccountingValidationException('Commercial document requires at least 1 line.');
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $partyId, $type, $flow,
            $docDate, $dueDate, $acceptanceDate, $placeOfSupplyState, $referenceNo,
            $isReverseCharge, $isTaxInclusive, $autoRoundOff, $sourceDocumentId,
            $salesmanCode, $routeName, $notes, $postImmediately, $creditOverrideBy,
            $currency, $exchangeRate, $lines, $actor
        ): CommercialDocument {
            $company = Company::query()->findOrFail($companyId);
            $branch = Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
            FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
            $party = Party::query()->where('company_id', $companyId)->findOrFail($partyId);

            $docCurrency = strtoupper(trim($currency ?? $company->base_currency));
            $docFxRate = $docCurrency === $company->base_currency
                ? '1.000000'
                : Money::normalizeFxRate($exchangeRate ?? throw new AccountingValidationException("exchange_rate is required for foreign currency {$docCurrency}."));

            $posState = trim($placeOfSupplyState ?? $party->place_of_supply_state);
            $computed = $this->computeDocumentLinesAndTotals(
                companyId: $companyId,
                company: $company,
                branch: $branch,
                type: $type,
                flow: $flow,
                docCurrency: $docCurrency,
                posState: $posState,
                isReverseCharge: $isReverseCharge,
                isTaxInclusive: $isTaxInclusive,
                autoRoundOff: $autoRoundOff,
                lines: $lines,
            );
            $computedLines = $computed['lines'];
            $subtotal = $computed['subtotal_minor'];
            $discountSum = $computed['discount_minor'];
            $taxableSum = $computed['taxable_minor'];
            $cgstSum = $computed['cgst_minor'];
            $sgstSum = $computed['sgst_minor'];
            $igstSum = $computed['igst_minor'];
            $cessSum = $computed['cess_minor'];
            $roundOff = $computed['round_off_minor'];
            $grandTotal = $computed['grand_total_minor'];

            $resolvedDue = $dueDate;
            if ($resolvedDue === null && $party->credit_days > 0) {
                $resolvedDue = date('Y-m-d', strtotime($docDate." +{$party->credit_days} days"));
            } elseif ($resolvedDue === null) {
                $resolvedDue = $docDate;
            }

            $docNo = $this->allocateDocNo($companyId, $branchId, $financialYearId, $type, $branch->code, $company);
            $initialStatus = in_array($type, self::POSTABLE_DOCS, true) ? 'DRAFT' : 'OPEN';

            $doc = CommercialDocument::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'party_id' => $partyId,
                'doc_type' => $type,
                'flow_direction' => $flow,
                'doc_no' => $docNo,
                'doc_date' => $docDate,
                'due_date' => $resolvedDue,
                'acceptance_date' => $acceptanceDate ?? ($type === 'PURCHASE_BILL' ? $docDate : null),
                'reference_no' => $referenceNo,
                'source_document_id' => $sourceDocumentId,
                'place_of_supply_state' => $posState,
                'is_reverse_charge' => $isReverseCharge,
                'is_tax_inclusive' => $isTaxInclusive,
                'currency' => $docCurrency,
                'exchange_rate' => $docFxRate,
                'subtotal_minor' => $subtotal,
                'discount_minor' => $discountSum,
                'taxable_minor' => $taxableSum,
                'cgst_minor' => $cgstSum,
                'sgst_minor' => $sgstSum,
                'igst_minor' => $igstSum,
                'cess_minor' => $cessSum,
                'round_off_minor' => $roundOff,
                'grand_total_minor' => $grandTotal,
                'settled_minor' => 0,
                'status' => $initialStatus,
                'portal_status' => $type === 'QUOTE' ? 'SENT' : 'NONE',
                'salesman_code' => $salesmanCode ?? $party->salesman_code,
                'route_name' => $routeName ?? $party->route_name,
                'notes' => $notes,
                'created_by' => $actor,
            ]);

            foreach ($computedLines as $lineRow) {
                CommercialDocumentLine::query()->create(['document_id' => $doc->id, ...$lineRow]);
            }

            $this->auditLog->append($companyId, 'COMMERCIAL_DOC', $doc->id, 'CREATE', $actor, after: $doc->load('lines')->toArray());

            if ($postImmediately && in_array($type, self::POSTABLE_DOCS, true)) {
                return $this->postDocument($companyId, $doc->id, $creditOverrideBy, $actor);
            }

            return $doc->fresh(['lines', 'party']);
        });
    }

    /**
     * Edit an unposted commercial document (DRAFT, OPEN, or PENDING_APPROVAL).
     */
    public function updateDraftDocument(
        int $companyId,
        int $documentId,
        string $docDate,
        array $lines,
        ?string $notes = null,
        string $actor = 'system',
    ): CommercialDocument {
        if ($lines === []) {
            throw new AccountingValidationException('Commercial document requires at least 1 line.');
        }

        return DB::transaction(function () use ($companyId, $documentId, $docDate, $lines, $notes, $actor): CommercialDocument {
            $doc = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($documentId);

            if (! in_array($doc->status, ['DRAFT', 'OPEN', 'PENDING_APPROVAL'], true)) {
                throw new AccountingValidationException("Only DRAFT/OPEN/PENDING_APPROVAL documents can be edited (current: {$doc->status}).");
            }
            if ($doc->voucher_id !== null) {
                throw new AccountingValidationException('Posted document cannot be edited directly; issue a Credit/Debit Note or reverse the voucher.');
            }

            $company = Company::query()->findOrFail($companyId);
            $branch = Branch::query()->where('company_id', $companyId)->findOrFail($doc->branch_id);
            $before = $doc->toArray();

            $computed = $this->computeDocumentLinesAndTotals(
                companyId: $companyId,
                company: $company,
                branch: $branch,
                type: $doc->doc_type,
                flow: $doc->flow_direction,
                docCurrency: $doc->currency,
                posState: (string) $doc->place_of_supply_state,
                isReverseCharge: (bool) $doc->is_reverse_charge,
                isTaxInclusive: (bool) $doc->is_tax_inclusive,
                autoRoundOff: true,
                lines: $lines,
            );

            $doc->doc_date = $docDate;
            $doc->subtotal_minor = $computed['subtotal_minor'];
            $doc->discount_minor = $computed['discount_minor'];
            $doc->taxable_minor = $computed['taxable_minor'];
            $doc->cgst_minor = $computed['cgst_minor'];
            $doc->sgst_minor = $computed['sgst_minor'];
            $doc->igst_minor = $computed['igst_minor'];
            $doc->cess_minor = $computed['cess_minor'];
            $doc->round_off_minor = $computed['round_off_minor'];
            $doc->grand_total_minor = $computed['grand_total_minor'];
            if ($notes !== null) {
                $doc->notes = $notes;
            }
            $doc->save();

            CommercialDocumentLine::query()->where('document_id', $doc->id)->delete();
            foreach ($computed['lines'] as $lineRow) {
                CommercialDocumentLine::query()->create(['document_id' => $doc->id, ...$lineRow]);
            }

            $fresh = $doc->fresh(['lines', 'party']);
            $this->auditLog->append($companyId, 'COMMERCIAL_DOC', $doc->id, 'UPDATE_DRAFT', $actor, before: $before, after: $fresh->toArray());

            return $fresh;
        });
    }

    /**
     * Cancel an unposted commercial document cleanly (immutable GL records stay intact).
     */
    public function cancelDocument(
        int $companyId,
        int $documentId,
        string $reason = 'Cancelled',
        string $actor = 'system',
    ): CommercialDocument {
        return DB::transaction(function () use ($companyId, $documentId, $reason, $actor): CommercialDocument {
            $doc = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->findOrFail($documentId);

            if (in_array($doc->status, ['POSTED', 'PARTIALLY_PAID', 'PAID'], true) || $doc->voucher_id !== null) {
                throw new AccountingValidationException("Posted document {$doc->doc_no} cannot be cancelled; reverse its GL voucher or issue a Credit/Debit Note.");
            }
            if (in_array($doc->status, ['CANCELLED', 'CONVERTED'], true)) {
                throw new AccountingValidationException("Document {$doc->doc_no} is already {$doc->status}.");
            }

            $before = $doc->toArray();
            $doc->status = 'CANCELLED';
            $doc->notes = trim(($doc->notes ? $doc->notes.' | ' : '').'Cancelled: '.$reason);
            $doc->save();

            $this->auditLog->append($companyId, 'COMMERCIAL_DOC', $doc->id, 'CANCEL', $actor, before: $before, after: $doc->toArray());

            return $doc->fresh(['lines', 'party']);
        });
    }

    /**
     * Shared tax, discount, and Indian GST computation for both document creation and draft updates.
     *
     * @return array<string, mixed>
     */
    private function computeDocumentLinesAndTotals(
        int $companyId,
        Company $company,
        Branch $branch,
        string $type,
        string $flow,
        string $docCurrency,
        string $posState,
        bool $isReverseCharge,
        bool $isTaxInclusive,
        bool $autoRoundOff,
        array $lines,
    ): array {
        $isInterState = ($type === 'EXPORT_INVOICE') || ($branch->state_code !== $posState);
        $zeroTaxDoc = in_array($type, ['EXPORT_INVOICE', 'BILL_OF_SUPPLY'], true);
        $defaultAccountCode = $flow === 'SALES' ? '4001' : '5001';
        $defaultAccountId = (int) Account::query()
            ->where('company_id', $companyId)
            ->where('code', $defaultAccountCode)
            ->value('id');

        $computedLines = [];
        $subtotal = $discountSum = $taxableSum = $cgstSum = $sgstSum = $igstSum = $cessSum = 0;

        foreach ($lines as $idx => $line) {
            $qtyStr = bcadd((string) $line['quantity'], '0', 6);
            if (bccomp($qtyStr, '0', 6) <= 0) {
                throw new AccountingValidationException('Line quantity must be > 0.');
            }
            $unitPrice = (int) $line['unit_price_minor'];
            $gross = $this->roundHalfUpInt(bcmul($qtyStr, (string) $unitPrice, 6));

            $discBps = (int) ($line['discount_bps'] ?? 0);
            $disc = isset($line['discount_minor']) && $line['discount_minor'] !== null
                ? (int) $line['discount_minor']
                : $this->roundHalfUpInt(bcdiv(bcmul((string) $gross, (string) $discBps, 6), '10000', 6));

            $netAmount = max(0, $gross - $disc);
            $gstBps = $zeroTaxDoc ? 0 : (int) ($line['gst_rate_bps'] ?? 0);

            if ($isTaxInclusive && $gstBps > 0) {
                $taxable = $this->roundHalfUpInt(bcdiv(bcmul((string) $netAmount, '10000', 6), (string) (10000 + $gstBps), 6));
                $gstTotal = $netAmount - $taxable;
            } else {
                $taxable = $netAmount;
                $gstTotal = $gstBps > 0
                    ? $this->roundHalfUpInt(bcdiv(bcmul((string) $taxable, (string) $gstBps, 6), '10000', 6))
                    : 0;
            }

            if ($isInterState) {
                $cgst = 0;
                $sgst = 0;
                $igst = $gstTotal;
            } else {
                $cgst = intdiv($gstTotal, 2);
                $sgst = $gstTotal - $cgst;
                $igst = 0;
            }
            $cess = (int) ($line['cess_minor'] ?? 0);
            $lineTotal = $taxable + $cgst + $sgst + $igst + $cess;

            $accountId = (int) ($line['account_id'] ?? $defaultAccountId);
            Account::query()->where('company_id', $companyId)->findOrFail($accountId);

            $computedLines[] = [
                'line_no' => $idx + 1,
                'source_line_id' => $line['source_line_id'] ?? null,
                'account_id' => $accountId,
                'cost_centre_id' => $line['cost_centre_id'] ?? null,
                'item_id' => $line['item_id'] ?? null,
                'godown_id' => $line['godown_id'] ?? null,
                'unit_id' => $line['unit_id'] ?? null,
                'item_code' => $line['item_code'] ?? null,
                'description' => trim($line['description']),
                'hsn_sac' => $line['hsn_sac'] ?? null,
                'unit_name' => $line['unit_name'] ?? 'NOS',
                'quantity' => $qtyStr,
                'unit_price_minor' => $unitPrice,
                'discount_bps' => $discBps,
                'discount_minor' => $disc,
                'taxable_minor' => $taxable,
                'gst_rate_bps' => $gstBps,
                'cgst_minor' => $cgst,
                'sgst_minor' => $sgst,
                'igst_minor' => $igst,
                'cess_minor' => $cess,
                'line_total_minor' => $lineTotal,
            ];

            $subtotal += $gross;
            $discountSum += $disc;
            $taxableSum += $taxable;
            $cgstSum += $cgst;
            $sgstSum += $sgst;
            $igstSum += $igst;
            $cessSum += $cess;
        }

        $partyPortionBeforeRound = ($isReverseCharge && $type === 'PURCHASE_BILL')
            ? $taxableSum
            : ($taxableSum + $cgstSum + $sgstSum + $igstSum + $cessSum);

        $docScale = $docCurrency === $company->base_currency
            ? $company->currency_scale
            : (int) (CurrencyDefinition::query()->where('company_id', $companyId)->where('code', $docCurrency)->value('scale') ?? 100);

        $roundOff = 0;
        $grandTotal = $partyPortionBeforeRound;
        if ($autoRoundOff && $docScale > 1 && $docCurrency === $company->base_currency) {
            $scale = $docScale;
            $rem = $partyPortionBeforeRound % $scale;
            if ($rem !== 0) {
                $rounded = $rem >= ($scale / 2)
                    ? $partyPortionBeforeRound + ($scale - $rem)
                    : $partyPortionBeforeRound - $rem;
                $roundOff = $rounded - $partyPortionBeforeRound;
                $grandTotal = $rounded;
            }
        }

        return [
            'lines' => $computedLines,
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discountSum,
            'taxable_minor' => $taxableSum,
            'cgst_minor' => $cgstSum,
            'sgst_minor' => $sgstSum,
            'igst_minor' => $igstSum,
            'cess_minor' => $cessSum,
            'round_off_minor' => $roundOff,
            'grand_total_minor' => $grandTotal,
        ];
    }

    /**
     * Convert an upstream pipeline document (e.g. Quote -> SO -> Challan -> Invoice, or PO -> GRN -> Bill).
     *
     * @param array<int, string|int>|null $lineQuantities Optional [source_line_id => qty] for partial conversion
     */
    public function convertDocument(
        int $companyId,
        int $sourceDocumentId,
        string $targetDocType,
        string $docDate,
        ?array $lineQuantities = null,
        bool $postImmediately = false,
        ?string $creditOverrideBy = null,
        ?string $currency = null,
        ?string $exchangeRate = null,
        string $actor = 'system',
    ): CommercialDocument {
        $target = strtoupper(trim($targetDocType));

        return DB::transaction(function () use (
            $companyId, $sourceDocumentId, $target, $docDate, $lineQuantities, $postImmediately, $creditOverrideBy, $actor
        ): CommercialDocument {
            $source = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->with('lines')
                ->lockForUpdate()
                ->findOrFail($sourceDocumentId);

            $allowedTargets = self::CONVERSION_MAP[$source->doc_type] ?? [];
            if (! in_array($target, $allowedTargets, true)) {
                throw new AccountingValidationException(
                    "Cannot convert {$source->doc_type} to {$target}."
                );
            }
            if (in_array($source->status, ['CANCELLED', 'REJECTED', 'CONVERTED'], true)) {
                throw new AccountingValidationException("Source document {$source->doc_no} is {$source->status} and cannot be converted.");
            }

            $newLines = [];
            $allFullyConverted = true;

            foreach ($source->lines as $srcLine) {
                $remaining = bcsub((string) $srcLine->quantity, (string) $srcLine->converted_quantity, 6);
                if (bccomp($remaining, '0', 6) <= 0) {
                    continue;
                }

                $qtyToConvert = $lineQuantities !== null && isset($lineQuantities[$srcLine->id])
                    ? bcadd((string) $lineQuantities[$srcLine->id], '0', 6)
                    : $remaining;

                if (bccomp($qtyToConvert, '0', 6) <= 0) {
                    $allFullyConverted = false;
                    continue;
                }
                if (bccomp($qtyToConvert, $remaining, 6) > 0) {
                    throw new AccountingValidationException(
                        "Cannot convert qty {$qtyToConvert} exceeding remaining {$remaining} on line {$srcLine->line_no}."
                    );
                }

                $srcLine->converted_quantity = bcadd((string) $srcLine->converted_quantity, $qtyToConvert, 6);
                $srcLine->save();

                if (bccomp($srcLine->converted_quantity, (string) $srcLine->quantity, 6) < 0) {
                    $allFullyConverted = false;
                }

                $newLines[] = [
                    'source_line_id' => $srcLine->id,
                    'account_id' => $srcLine->account_id,
                    'cost_centre_id' => $srcLine->cost_centre_id,
                    'item_id' => $srcLine->item_id,
                    'godown_id' => $srcLine->godown_id,
                    'unit_id' => $srcLine->unit_id,
                    'item_code' => $srcLine->item_code,
                    'description' => $srcLine->description,
                    'hsn_sac' => $srcLine->hsn_sac,
                    'unit_name' => $srcLine->unit_name,
                    'quantity' => $qtyToConvert,
                    'unit_price_minor' => $srcLine->unit_price_minor,
                    'discount_bps' => $srcLine->discount_bps,
                    'gst_rate_bps' => $srcLine->gst_rate_bps,
                    'cess_minor' => $srcLine->cess_minor,
                ];
            }

            if ($newLines === []) {
                throw new AccountingValidationException("No unconverted quantities remain on {$source->doc_no}.");
            }

            // Only pre-invoice stages transition to CONVERTED / PARTIALLY_CONVERTED; invoices stay POSTED when CN/DN is issued.
            if (! in_array($source->doc_type, ['TAX_INVOICE', 'PURCHASE_BILL'], true)) {
                $source->status = $allFullyConverted ? 'CONVERTED' : 'PARTIALLY_CONVERTED';
                $source->save();
            }

            return $this->createDocument(
                companyId: $companyId,
                branchId: $source->branch_id,
                financialYearId: $source->financial_year_id,
                partyId: $source->party_id,
                docType: $target,
                docDate: $docDate,
                lines: $newLines,
                placeOfSupplyState: $source->place_of_supply_state,
                referenceNo: $source->doc_no,
                isReverseCharge: $source->is_reverse_charge,
                isTaxInclusive: $source->is_tax_inclusive,
                sourceDocumentId: $source->id,
                salesmanCode: $source->salesman_code,
                routeName: $source->route_name,
                notes: $source->notes,
                postImmediately: $postImmediately,
                creditOverrideBy: $creditOverrideBy,
                currency: $source->currency,
                exchangeRate: (string) $source->exchange_rate,
                actor: $actor,
            );
        });
    }

    /**
     * Post an Invoice, Purchase Bill, Credit Note, or Debit Note atomically into the General Ledger.
     */
    public function postDocument(
        int $companyId,
        int $documentId,
        ?string $creditOverrideBy = null,
        string $actor = 'system',
    ): CommercialDocument {
        return DB::transaction(function () use ($companyId, $documentId, $creditOverrideBy, $actor): CommercialDocument {
            $doc = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->with(['lines', 'party'])
                ->lockForUpdate()
                ->findOrFail($documentId);

            if (! in_array($doc->doc_type, self::POSTABLE_DOCS, true)) {
                throw new AccountingValidationException("Document type {$doc->doc_type} does not post to General Ledger.");
            }
            if (! in_array($doc->status, ['DRAFT', 'PENDING_APPROVAL'], true)) {
                throw new AccountingValidationException("Document {$doc->doc_no} is already {$doc->status}.");
            }

            $company = Company::query()->findOrFail($companyId);
            $docCurrency = strtoupper((string) ($doc->currency ?: $company->base_currency));
            $rawFxRate = $docCurrency === $company->base_currency ? '1.000000' : Money::normalizeFxRate((string) $doc->exchange_rate);
            $ledgerFxRate = $this->resolveEffectiveLedgerRate($companyId, $docCurrency, $company->base_currency, $rawFxRate, $company->currency_scale);

            // Credit Control Check on Sales Invoices (evaluated in base currency)
            if (in_array($doc->doc_type, ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'], true)) {
                $creditBaseMinor = $docCurrency === $company->base_currency
                    ? $doc->grand_total_minor
                    : Money::convertToBaseMinor($doc->grand_total_minor, $ledgerFxRate);
                $credit = $this->creditControl->evaluateCustomerCredit(
                    $companyId,
                    $doc->party_id,
                    $creditBaseMinor,
                    $doc->doc_date->format('Y-m-d'),
                );
                if (! $credit['allowed'] && $creditOverrideBy === null) {
                    throw new CreditLimitExceededException(implode(' ', $credit['warnings']));
                }
                if ($credit['requires_approval'] && $creditOverrideBy === null && $doc->status !== 'PENDING_APPROVAL') {
                    $doc->status = 'PENDING_APPROVAL';
                    $doc->credit_warning_note = implode(' ', $credit['warnings']);
                    $doc->save();

                    return $doc->fresh(['lines', 'party']);
                }
                if ($credit['warnings'] !== []) {
                    $doc->credit_warning_note = implode(' ', $credit['warnings']);
                    $doc->credit_override_by = $creditOverrideBy;
                }
            }

            $partyAccountId = $doc->party->account_id;
            if ($partyAccountId === null) {
                throw new AccountingValidationException("Party {$doc->party->name} has no linked ledger account.");
            }

            $sysAccounts = Account::query()
                ->where('company_id', $companyId)
                ->whereIn('code', ['1201', '1202', '1203', '2001', '2002', '2003', '5299'])
                ->pluck('id', 'code');

            $isCreditReturn = $doc->doc_type === 'CREDIT_NOTE';
            $isDebitReturn = $doc->doc_type === 'DEBIT_NOTE';
            $isSalesSide = $doc->flow_direction === 'SALES';

            // On Sales Invoice / Purchase Debit Note: Party is DR, Income/Expense & Tax are CR (opposite for Purchase Bill / Credit Note)
            $partySide = (($isSalesSide && ! $isCreditReturn) || $isDebitReturn) ? 'DR' : 'CR';
            $counterSide = $partySide === 'DR' ? 'CR' : 'DR';

            $voucherLines = [
                new VoucherLineData(
                    accountId: (int) $partyAccountId,
                    entryType: $partySide,
                    amountMinor: $doc->grand_total_minor,
                    currency: $docCurrency,
                    exchangeRate: $ledgerFxRate,
                    lineNarration: "{$doc->doc_type} {$doc->doc_no}",
                ),
            ];

            foreach ($doc->lines as $line) {
                if ($line->taxable_minor > 0) {
                    $voucherLines[] = new VoucherLineData(
                        accountId: $line->account_id,
                        entryType: $counterSide,
                        amountMinor: $line->taxable_minor,
                        costCentreId: $line->cost_centre_id,
                        currency: $docCurrency,
                        exchangeRate: $ledgerFxRate,
                        lineNarration: $line->description,
                    );
                }
            }

            if ($doc->is_reverse_charge && $doc->doc_type === 'PURCHASE_BILL') {
                // Reverse Charge: record both Input Tax Credit (DR) and Output RCM Liability (CR)
                $this->appendGstLegs($voucherLines, $sysAccounts, $doc->cgst_minor, $doc->sgst_minor, $doc->igst_minor + $doc->cess_minor, 'DR', '1201', '1202', '1203', 'RCM Input', $docCurrency, $ledgerFxRate);
                $this->appendGstLegs($voucherLines, $sysAccounts, $doc->cgst_minor, $doc->sgst_minor, $doc->igst_minor + $doc->cess_minor, 'CR', '2001', '2002', '2003', 'RCM Output', $docCurrency, $ledgerFxRate);
            } else {
                $cgstCode = $isSalesSide ? '2001' : '1201';
                $sgstCode = $isSalesSide ? '2002' : '1202';
                $igstCode = $isSalesSide ? '2003' : '1203';
                $this->appendGstLegs($voucherLines, $sysAccounts, $doc->cgst_minor, $doc->sgst_minor, $doc->igst_minor + $doc->cess_minor, $counterSide, $cgstCode, $sgstCode, $igstCode, 'GST', $docCurrency, $ledgerFxRate);
            }

            if ($doc->round_off_minor !== 0) {
                // If roundOff > 0 on Sales, Party DR increased so Round Off needs CR; if < 0, Round Off needs DR.
                $roSide = $doc->round_off_minor > 0 ? $counterSide : $partySide;
                $voucherLines[] = new VoucherLineData(
                    accountId: (int) $sysAccounts['5299'],
                    entryType: $roSide,
                    amountMinor: abs($doc->round_off_minor),
                    currency: $docCurrency,
                    exchangeRate: $ledgerFxRate,
                    lineNarration: 'Invoice Round Off',
                );
            }

            if ($docCurrency !== $company->base_currency) {
                $drBaseSum = 0;
                $crBaseSum = 0;
                foreach ($voucherLines as $vl) {
                    $bMinor = Money::convertToBaseMinor($vl->amountMinor, $vl->exchangeRate);
                    if ($vl->entryType === 'DR') {
                        $drBaseSum += $bMinor;
                    } else {
                        $crBaseSum += $bMinor;
                    }
                }
                $fxDiff = $drBaseSum - $crBaseSum;
                if ($fxDiff !== 0) {
                    $voucherLines[] = new VoucherLineData(
                        accountId: (int) $sysAccounts['5299'],
                        entryType: $fxDiff > 0 ? 'CR' : 'DR',
                        amountMinor: abs($fxDiff),
                        currency: $company->base_currency,
                        exchangeRate: '1.000000',
                        lineNarration: 'FX Multi-Leg Rounding Adjustment',
                    );
                }
            }

            $voucherType = match ($doc->doc_type) {
                'CREDIT_NOTE' => 'CREDIT_NOTE',
                'DEBIT_NOTE' => 'DEBIT_NOTE',
                'PURCHASE_BILL' => 'PURCHASE',
                default => 'SALES',
            };

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $doc->branch_id,
                financialYearId: $doc->financial_year_id,
                voucherType: $voucherType,
                voucherDate: $doc->doc_date->format('Y-m-d'),
                lines: $voucherLines,
                narration: "{$doc->doc_type} {$doc->doc_no} - {$doc->party->name}",
                referenceNo: $doc->doc_no,
                postImmediately: true,
                actor: $actor,
            );

            $doc->voucher_id = $voucher->id;
            $doc->status = 'POSTED';
            $doc->save();

            // Record automated inventory inward/outward movements for inventory-linked lines.
            $defaultGodownId = null;
            foreach ($doc->lines as $line) {
                if ($line->item_id === null) {
                    continue;
                }
                $gid = $line->godown_id ?? $doc->godown_id ?? ($defaultGodownId ??= (int) Godown::query()
                    ->where('company_id', $companyId)
                    ->orderByDesc('is_default')
                    ->value('id'));
                if ($gid <= 0) {
                    continue;
                }

                $docDateStr = $doc->doc_date->format('Y-m-d');
                $unitTaxableCostRaw = (int) round((float) bcdiv((string) $line->taxable_minor, (string) $line->quantity, 4));
                $unitTaxableCost = ($docCurrency === $company->base_currency || $unitTaxableCostRaw <= 0)
                    ? $unitTaxableCostRaw
                    : Money::convertToBaseMinor($unitTaxableCostRaw, $ledgerFxRate);
                if ($doc->doc_type === 'PURCHASE_BILL') {
                    $this->inventory->recordInward(
                        companyId: $companyId,
                        branchId: $doc->branch_id,
                        godownId: $gid,
                        itemId: $line->item_id,
                        qty: $line->quantity,
                        unitCostMinor: $unitTaxableCost,
                        movementDate: $docDateStr,
                        movementType: 'PURCHASE_IN',
                        unitId: $line->unit_id,
                        referenceType: 'COMMERCIAL_DOC',
                        referenceId: $doc->id,
                        voucherId: $voucher->id,
                    );
                } elseif (in_array($doc->doc_type, ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'], true)) {
                    $this->inventory->recordOutward(
                        companyId: $companyId,
                        branchId: $doc->branch_id,
                        godownId: $gid,
                        itemId: $line->item_id,
                        qty: $line->quantity,
                        movementDate: $docDateStr,
                        movementType: 'SALES_OUT',
                        unitId: $line->unit_id,
                        referenceType: 'COMMERCIAL_DOC',
                        referenceId: $doc->id,
                        voucherId: $voucher->id,
                    );
                } elseif ($doc->doc_type === 'CREDIT_NOTE') {
                    $this->inventory->recordInward(
                        companyId: $companyId,
                        branchId: $doc->branch_id,
                        godownId: $gid,
                        itemId: $line->item_id,
                        qty: $line->quantity,
                        unitCostMinor: $unitTaxableCost,
                        movementDate: $docDateStr,
                        movementType: 'RETURN_IN',
                        unitId: $line->unit_id,
                        referenceType: 'COMMERCIAL_DOC',
                        referenceId: $doc->id,
                        voucherId: $voucher->id,
                    );
                } elseif ($doc->doc_type === 'DEBIT_NOTE') {
                    $this->inventory->recordOutward(
                        companyId: $companyId,
                        branchId: $doc->branch_id,
                        godownId: $gid,
                        itemId: $line->item_id,
                        qty: $line->quantity,
                        movementDate: $docDateStr,
                        movementType: 'RETURN_OUT',
                        unitId: $line->unit_id,
                        referenceType: 'COMMERCIAL_DOC',
                        referenceId: $doc->id,
                        voucherId: $voucher->id,
                    );
                }
            }

            // Record Bill-by-Bill Reference (or adjust against source invoice on Credit/Debit Note)
            if (in_array($doc->doc_type, ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY', 'PURCHASE_BILL'], true)) {
                BillAllocation::query()->create([
                    'company_id' => $companyId,
                    'party_id' => $doc->party_id,
                    'voucher_id' => $voucher->id,
                    'document_id' => $doc->id,
                    'allocation_type' => 'NEW_REF',
                    'bill_ref_no' => $doc->doc_no,
                    'allocation_date' => $doc->doc_date->format('Y-m-d'),
                    'entry_type' => $partySide,
                    'amount_minor' => $doc->grand_total_minor,
                    'notes' => "New {$doc->doc_type} bill reference",
                ]);
            } elseif ($doc->source_document_id !== null) {
                $targetBill = CommercialDocument::query()->lockForUpdate()->find($doc->source_document_id);
                if ($targetBill && ($targetBill->grand_total_minor - $targetBill->settled_minor) > 0) {
                    $apply = min($doc->grand_total_minor, $targetBill->grand_total_minor - $targetBill->settled_minor);
                    $targetBill->settled_minor += $apply;
                    $targetBill->status = $targetBill->settled_minor >= $targetBill->grand_total_minor ? 'PAID' : 'PARTIALLY_PAID';
                    $targetBill->save();

                    BillAllocation::query()->create([
                        'company_id' => $companyId,
                        'party_id' => $doc->party_id,
                        'voucher_id' => $voucher->id,
                        'document_id' => $targetBill->id,
                        'allocation_type' => 'AGAINST_REF',
                        'bill_ref_no' => $targetBill->doc_no,
                        'allocation_date' => $doc->doc_date->format('Y-m-d'),
                        'entry_type' => $partySide,
                        'amount_minor' => $apply,
                        'notes' => "Adjusted via {$doc->doc_type} {$doc->doc_no}",
                    ]);
                }
            }

            $this->auditLog->append($companyId, 'COMMERCIAL_DOC', $doc->id, 'POST', $actor, after: [
                'doc_no' => $doc->doc_no,
                'voucher_id' => $voucher->id,
                'grand_total_minor' => $doc->grand_total_minor,
            ]);

            return $doc->fresh(['lines', 'party']);
        });
    }

    /**
     * @param list<VoucherLineData> $voucherLines
     */
    private function appendGstLegs(
        array &$voucherLines,
        \Illuminate\Support\Collection $sysAccounts,
        int $cgst,
        int $sgst,
        int $igstPlusCess,
        string $side,
        string $cgstCode,
        string $sgstCode,
        string $igstCode,
        string $label,
        ?string $currency = null,
        string $exchangeRate = '1.000000',
    ): void {
        if ($cgst > 0) {
            $voucherLines[] = new VoucherLineData((int) $sysAccounts[$cgstCode], $side, $cgst, currency: $currency, exchangeRate: $exchangeRate, lineNarration: "{$label} CGST");
        }
        if ($sgst > 0) {
            $voucherLines[] = new VoucherLineData((int) $sysAccounts[$sgstCode], $side, $sgst, currency: $currency, exchangeRate: $exchangeRate, lineNarration: "{$label} SGST");
        }
        if ($igstPlusCess > 0) {
            $voucherLines[] = new VoucherLineData((int) $sysAccounts[$igstCode], $side, $igstPlusCess, currency: $currency, exchangeRate: $exchangeRate, lineNarration: "{$label} IGST");
        }
    }

    private function resolveEffectiveLedgerRate(
        int $companyId,
        string $docCurrency,
        string $baseCurrency,
        string $rate,
        int $baseScale,
    ): string {
        if ($docCurrency === $baseCurrency) {
            return '1.000000';
        }
        $docScale = (int) (CurrencyDefinition::query()->where('company_id', $companyId)->where('code', $docCurrency)->value('scale') ?? 100);
        if ($docScale === $baseScale) {
            return $rate;
        }

        return Money::normalizeFxRate(bcdiv(bcmul($rate, (string) $baseScale, 8), (string) $docScale, 6));
    }

    private function allocateDocNo(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $docType,
        string $branchCode,
        Company $company,
    ): string {
        $fy = FinancialYear::query()->findOrFail($financialYearId);
        $series = DocumentSeries::query()
            ->where('company_id', $companyId)
            ->where('branch_id', $branchId)
            ->where('financial_year_id', $financialYearId)
            ->where('doc_type', $docType)
            ->lockForUpdate()
            ->first();

        if (! $series) {
            $short = self::DOC_PREFIXES[$docType] ?? 'DOC';
            $series = DocumentSeries::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'financial_year_id' => $financialYearId,
                'doc_type' => $docType,
                'prefix' => "{$short}/{$branchCode}/{$fy->code}/",
                'next_number' => 1,
                'padding' => 4,
            ]);
            $series = DocumentSeries::query()->lockForUpdate()->findOrFail($series->id);
        }

        $seq = $series->next_number;
        $series->next_number = $seq + 1;
        $series->save();

        return $series->prefix.str_pad((string) $seq, $series->padding, '0', STR_PAD_LEFT);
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
