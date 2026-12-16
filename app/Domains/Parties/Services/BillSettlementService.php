<?php

declare(strict_types=1);

namespace App\Domains\Parties\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Parties\Models\BillAllocation;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use Illuminate\Support\Facades\DB;

/**
 * Handles Bill-by-Bill AR/AP settlements (NEW_REF, AGAINST_REF, ADVANCE, ON_ACCOUNT),
 * Auto-FIFO bill matching, AR/AP Aging, MSME Sec 43B(h) 45-day alerts, and Salesman/Route analytics.
 */
final class BillSettlementService
{
    public function __construct(
        private readonly LedgerService $ledger,
    ) {}

    /**
     * Record a Customer Receipt or Vendor Payment and allocate it against open bills or as advance.
     *
     * @param list<array{document_id:int, amount_minor:int}> $allocations
     * @return array{voucher: \App\Domains\Accounting\Models\Voucher, allocations: list<BillAllocation>}
     */
    public function recordPartyReceiptOrPayment(
        int $companyId,
        int $branchId,
        int $financialYearId,
        int $partyId,
        int $cashOrBankAccountId,
        int $amountMinor,
        string $settlementDate,
        string $direction,
        array $allocations = [],
        bool $autoAllocateFifo = false,
        string $narration = '',
        ?string $referenceNo = null,
        string $actor = 'system',
    ): array {
        if ($amountMinor <= 0) {
            throw new AccountingValidationException('Settlement amount must be > 0.');
        }

        $dir = strtoupper(trim($direction));
        if (! in_array($dir, ['RECEIPT', 'PAYMENT'], true)) {
            throw new AccountingValidationException("direction must be 'RECEIPT' or 'PAYMENT'.");
        }

        return DB::transaction(function () use (
            $companyId, $branchId, $financialYearId, $partyId, $cashOrBankAccountId,
            $amountMinor, $settlementDate, $dir, $allocations, $autoAllocateFifo,
            $narration, $referenceNo, $actor
        ): array {
            $party = Party::query()->where('company_id', $companyId)->findOrFail($partyId);
            Account::query()->where('company_id', $companyId)->findOrFail($cashOrBankAccountId);
            if ($party->account_id === null) {
                throw new AccountingValidationException("Party {$party->name} has no linked account.");
            }

            // Receipt: Dr Bank/Cash, Cr Party. Payment: Dr Party, Cr Bank/Cash.
            $voucherLines = $dir === 'RECEIPT'
                ? [
                    new VoucherLineData($cashOrBankAccountId, 'DR', $amountMinor, lineNarration: $narration),
                    new VoucherLineData((int) $party->account_id, 'CR', $amountMinor, lineNarration: $narration),
                ]
                : [
                    new VoucherLineData((int) $party->account_id, 'DR', $amountMinor, lineNarration: $narration),
                    new VoucherLineData($cashOrBankAccountId, 'CR', $amountMinor, lineNarration: $narration),
                ];

            $voucher = $this->ledger->createVoucher(
                companyId: $companyId,
                branchId: $branchId,
                financialYearId: $financialYearId,
                voucherType: $dir,
                voucherDate: $settlementDate,
                lines: $voucherLines,
                narration: $narration !== '' ? $narration : "{$dir} - {$party->name}",
                referenceNo: $referenceNo,
                postImmediately: true,
                actor: $actor,
            );

            $partyLegSide = $dir === 'RECEIPT' ? 'CR' : 'DR';
            $targetDocTypes = $dir === 'RECEIPT'
                ? ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY']
                : ['PURCHASE_BILL'];

            $createdAllocations = [];
            $remaining = $amountMinor;

            if ($allocations === [] && $autoAllocateFifo) {
                $openDocs = CommercialDocument::query()
                    ->where('company_id', $companyId)
                    ->where('party_id', $partyId)
                    ->whereIn('doc_type', $targetDocTypes)
                    ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
                    ->orderBy('doc_date')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($openDocs as $doc) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $unpaid = max(0, $doc->grand_total_minor - $doc->settled_minor);
                    if ($unpaid <= 0) {
                        continue;
                    }
                    $apply = min($remaining, $unpaid);
                    $createdAllocations[] = $this->applyToDocument($companyId, $partyId, $voucher->id, $doc, $apply, $settlementDate, $partyLegSide);
                    $remaining -= $apply;
                }
            } else {
                foreach ($allocations as $alloc) {
                    $apply = (int) $alloc['amount_minor'];
                    if ($apply <= 0) {
                        throw new AccountingValidationException('Allocation amount_minor must be > 0.');
                    }
                    if ($apply > $remaining) {
                        throw new AccountingValidationException('Allocated bill total exceeds payment/receipt amount.');
                    }
                    $doc = CommercialDocument::query()
                        ->where('company_id', $companyId)
                        ->where('party_id', $partyId)
                        ->whereIn('doc_type', $targetDocTypes)
                        ->lockForUpdate()
                        ->findOrFail((int) $alloc['document_id']);

                    $unpaid = max(0, $doc->grand_total_minor - $doc->settled_minor);
                    if ($apply > $unpaid) {
                        throw new AccountingValidationException(
                            "Allocation {$apply} exceeds unpaid balance {$unpaid} on {$doc->doc_no}."
                        );
                    }
                    $createdAllocations[] = $this->applyToDocument($companyId, $partyId, $voucher->id, $doc, $apply, $settlementDate, $partyLegSide);
                    $remaining -= $apply;
                }
            }

            if ($remaining > 0) {
                $createdAllocations[] = BillAllocation::query()->create([
                    'company_id' => $companyId,
                    'party_id' => $partyId,
                    'voucher_id' => $voucher->id,
                    'document_id' => null,
                    'allocation_type' => $createdAllocations === [] ? 'ADVANCE' : 'ON_ACCOUNT',
                    'bill_ref_no' => $voucher->voucher_no,
                    'allocation_date' => $settlementDate,
                    'entry_type' => $partyLegSide,
                    'amount_minor' => $remaining,
                    'notes' => 'Unadjusted advance / on-account credit',
                ]);
            }

            return ['voucher' => $voucher, 'allocations' => $createdAllocations];
        });
    }

    /**
     * AR/AP Bill-by-Bill Aging Report (Not Due, 0-30, 31-60, 61-90, 90+ days).
     */
    public function getAgingReport(int $companyId, string $partyType = 'CUSTOMER', ?string $asOfDate = null): array
    {
        $asOf = $asOfDate ?? date('Y-m-d');
        $docTypes = strtoupper($partyType) === 'VENDOR'
            ? ['PURCHASE_BILL']
            : ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'];

        $docs = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->whereIn('doc_type', $docTypes)
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
            ->with('party')
            ->orderBy('due_date')
            ->get();

        $buckets = [
            'not_due_minor' => 0,
            '0_30_minor' => 0,
            '31_60_minor' => 0,
            '61_90_minor' => 0,
            '90_plus_minor' => 0,
        ];
        $bills = [];

        foreach ($docs as $doc) {
            $unpaid = max(0, $doc->grand_total_minor - $doc->settled_minor);
            if ($unpaid <= 0) {
                continue;
            }
            $due = ($doc->due_date ?? $doc->doc_date)->format('Y-m-d');
            $daysOverdue = (int) ((strtotime($asOf) - strtotime($due)) / 86400);

            if ($daysOverdue <= 0) {
                $bucket = 'not_due_minor';
            } elseif ($daysOverdue <= 30) {
                $bucket = '0_30_minor';
            } elseif ($daysOverdue <= 60) {
                $bucket = '31_60_minor';
            } elseif ($daysOverdue <= 90) {
                $bucket = '61_90_minor';
            } else {
                $bucket = '90_plus_minor';
            }

            $buckets[$bucket] += $unpaid;
            $bills[] = [
                'document_id' => $doc->id,
                'doc_no' => $doc->doc_no,
                'doc_date' => $doc->doc_date->format('Y-m-d'),
                'due_date' => $due,
                'party_id' => $doc->party_id,
                'party_name' => $doc->party->name,
                'grand_total_minor' => $doc->grand_total_minor,
                'settled_minor' => $doc->settled_minor,
                'unpaid_minor' => $unpaid,
                'days_overdue' => max(0, $daysOverdue),
                'bucket' => $bucket,
            ];
        }

        return [
            'as_of_date' => $asOf,
            'party_type' => strtoupper($partyType),
            'summary' => $buckets,
            'total_outstanding_minor' => array_sum($buckets),
            'bills' => $bills,
        ];
    }

    /**
     * MSME Section 43B(h) 45-Day Payables Compliance Report for Micro & Small Suppliers.
     */
    public function getMsmePayablesCompliance(int $companyId, ?string $asOfDate = null): array
    {
        $asOf = $asOfDate ?? date('Y-m-d');

        $bills = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('doc_type', 'PURCHASE_BILL')
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
            ->whereHas('party', fn ($q) => $q->where('is_msme', true)->whereIn('msme_type', ['MICRO', 'SMALL']))
            ->with('party')
            ->orderBy('acceptance_date')
            ->get();

        $items = [];
        $overdueTotal = 0;

        foreach ($bills as $bill) {
            $unpaid = max(0, $bill->grand_total_minor - $bill->settled_minor);
            if ($unpaid <= 0) {
                continue;
            }
            $acceptDate = ($bill->acceptance_date ?? $bill->doc_date)->format('Y-m-d');
            $deadline = date('Y-m-d', strtotime($acceptDate.' +45 days'));
            $daysElapsed = (int) ((strtotime($asOf) - strtotime($acceptDate)) / 86400);
            $daysRemaining = 45 - $daysElapsed;

            $risk = match (true) {
                $daysRemaining < 0 => 'OVERDUE_43B_H',
                $daysRemaining <= 7 => 'DUE_SOON',
                default => 'COMPLIANT',
            };
            if ($risk === 'OVERDUE_43B_H') {
                $overdueTotal += $unpaid;
            }

            $items[] = [
                'document_id' => $bill->id,
                'doc_no' => $bill->doc_no,
                'party_id' => $bill->party_id,
                'party_name' => $bill->party->name,
                'msme_type' => $bill->party->msme_type,
                'udyam_number' => $bill->party->udyam_number,
                'acceptance_date' => $acceptDate,
                'statutory_deadline' => $deadline,
                'days_elapsed' => $daysElapsed,
                'days_remaining' => $daysRemaining,
                'unpaid_minor' => $unpaid,
                'compliance_status' => $risk,
            ];
        }

        return [
            'as_of_date' => $asOf,
            'total_msme_overdue_minor' => $overdueTotal,
            'bills' => $items,
        ];
    }

    /**
     * Salesman & Route-Wise Sales Performance Summary (BUSY pattern).
     */
    public function getSalesmanRouteSummary(int $companyId, int $financialYearId): array
    {
        return DB::table('commercial_documents')
            ->where('company_id', $companyId)
            ->where('financial_year_id', $financialYearId)
            ->whereIn('doc_type', ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'])
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID', 'PAID'])
            ->groupBy('salesman_code', 'route_name')
            ->selectRaw("
                COALESCE(salesman_code, 'UNASSIGNED') AS salesman_code,
                COALESCE(route_name, 'GENERAL') AS route_name,
                COUNT(*) AS invoice_count,
                COALESCE(SUM(grand_total_minor), 0) AS total_billed_minor,
                COALESCE(SUM(settled_minor), 0) AS total_collected_minor
            ")
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    private function applyToDocument(
        int $companyId,
        int $partyId,
        int $voucherId,
        CommercialDocument $doc,
        int $applyMinor,
        string $date,
        string $partySide,
    ): BillAllocation {
        $doc->settled_minor += $applyMinor;
        $doc->status = $doc->settled_minor >= $doc->grand_total_minor ? 'PAID' : 'PARTIALLY_PAID';
        $doc->save();

        return BillAllocation::query()->create([
            'company_id' => $companyId,
            'party_id' => $partyId,
            'voucher_id' => $voucherId,
            'document_id' => $doc->id,
            'allocation_type' => 'AGAINST_REF',
            'bill_ref_no' => $doc->doc_no,
            'allocation_date' => $date,
            'entry_type' => $partySide,
            'amount_minor' => $applyMinor,
            'notes' => "Settled against {$doc->doc_no}",
        ]);
    }
}
