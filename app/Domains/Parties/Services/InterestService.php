<?php

declare(strict_types=1);

namespace App\Domains\Parties\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\InterestCharge;
use App\Domains\Parties\Models\Party;
use Illuminate\Support\Facades\DB;

/**
 * Computes and optionally posts Simple & Compound Monthly overdue interest on unpaid bills.
 */
final class InterestService
{
    public function __construct(
        private readonly LedgerService $ledger,
    ) {}

    /**
     * @return list<InterestCharge>
     */
    public function calculateForParty(
        int $companyId,
        int $partyId,
        string $asOfDate,
        bool $postToLedger = false,
        string $actor = 'system',
    ): array {
        return DB::transaction(function () use ($companyId, $partyId, $asOfDate, $postToLedger, $actor): array {
            $party = Party::query()->where('company_id', $companyId)->findOrFail($partyId);
            if ($party->interest_method === 'NONE' || $party->interest_rate_bps <= 0) {
                return [];
            }

            $docs = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->where('party_id', $partyId)
                ->whereIn('doc_type', ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'])
                ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
                ->orderBy('due_date')
                ->get();

            $interestIncomeId = (int) Account::query()
                ->where('company_id', $companyId)
                ->where('code', '4101')
                ->value('id');

            $results = [];
            foreach ($docs as $doc) {
                $unpaid = max(0, $doc->grand_total_minor - $doc->settled_minor);
                if ($unpaid <= 0) {
                    continue;
                }

                $due = ($doc->due_date ?? $doc->doc_date)->format('Y-m-d');
                $effectiveStart = date('Y-m-d', strtotime($due." +{$party->grace_days} days"));
                if ($asOfDate <= $effectiveStart) {
                    continue;
                }

                $overdueDays = (int) ((strtotime($asOfDate) - strtotime($effectiveStart)) / 86400);
                if ($overdueDays <= 0) {
                    continue;
                }

                $interestMinor = $this->computeInterestMinor(
                    principalMinor: $unpaid,
                    rateBps: $party->interest_rate_bps,
                    overdueDays: $overdueDays,
                    method: $party->interest_method,
                );
                if ($interestMinor <= 0) {
                    continue;
                }

                $voucherId = null;
                $status = 'CALCULATED';
                if ($postToLedger && $party->account_id !== null) {
                    $voucher = $this->ledger->createVoucher(
                        companyId: $companyId,
                        branchId: $doc->branch_id,
                        financialYearId: $doc->financial_year_id,
                        voucherType: 'DEBIT_NOTE',
                        voucherDate: $asOfDate,
                        lines: [
                            new VoucherLineData((int) $party->account_id, 'DR', $interestMinor, lineNarration: "Overdue interest on {$doc->doc_no}"),
                            new VoucherLineData($interestIncomeId, 'CR', $interestMinor, lineNarration: "Interest income ({$overdueDays}d)"),
                        ],
                        narration: "Overdue interest on {$doc->doc_no} ({$overdueDays} days @ ".($party->interest_rate_bps / 100).'%)',
                        referenceNo: $doc->doc_no,
                        postImmediately: true,
                        actor: $actor,
                    );
                    $voucherId = $voucher->id;
                    $status = 'POSTED';
                }

                $results[] = InterestCharge::query()->create([
                    'company_id' => $companyId,
                    'party_id' => $partyId,
                    'document_id' => $doc->id,
                    'voucher_id' => $voucherId,
                    'from_date' => $effectiveStart,
                    'to_date' => $asOfDate,
                    'overdue_days' => $overdueDays,
                    'principal_minor' => $unpaid,
                    'rate_bps' => $party->interest_rate_bps,
                    'method' => $party->interest_method,
                    'interest_minor' => $interestMinor,
                    'status' => $status,
                ]);
            }

            return $results;
        });
    }

    public function computeInterestMinor(int $principalMinor, int $rateBps, int $overdueDays, string $method): int
    {
        if ($method === 'SIMPLE') {
            // principal * (rateBps / 10000) * (overdueDays / 365)
            $num = bcmul(bcmul((string) $principalMinor, (string) $rateBps, 8), (string) $overdueDays, 8);
            $val = bcdiv($num, '3650000', 4);

            return (int) round((float) $val);
        }

        // COMPOUND_MONTHLY: principal * ((1 + r/12)^(days/30) - 1)
        $annualRate = $rateBps / 10000.0;
        $months = $overdueDays / 30.0;
        $factor = pow(1.0 + ($annualRate / 12.0), $months) - 1.0;

        return (int) round($principalMinor * $factor);
    }
}
