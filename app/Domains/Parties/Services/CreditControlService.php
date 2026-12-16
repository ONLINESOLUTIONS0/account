<?php

declare(strict_types=1);

namespace App\Domains\Parties\Services;

use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;

/**
 * Evaluates customer credit limits and overdue credit days before sales posting.
 */
final class CreditControlService
{
    /**
     * @return array{
     *     allowed: bool,
     *     requires_approval: bool,
     *     mode: string,
     *     current_outstanding_minor: int,
     *     projected_exposure_minor: int,
     *     credit_limit_minor: int,
     *     overdue_count: int,
     *     warnings: list<string>
     * }
     */
    public function evaluateCustomerCredit(
        int $companyId,
        int $partyId,
        int $additionalMinor,
        string $asOfDate,
    ): array {
        $party = Party::query()->where('company_id', $companyId)->findOrFail($partyId);

        $openInvoices = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->where('party_id', $partyId)
            ->whereIn('doc_type', ['TAX_INVOICE', 'EXPORT_INVOICE', 'BILL_OF_SUPPLY'])
            ->whereIn('status', ['POSTED', 'PARTIALLY_PAID'])
            ->get();

        $currentOutstanding = 0;
        $overdueCount = 0;

        foreach ($openInvoices as $inv) {
            $unpaid = max(0, $inv->grand_total_minor - $inv->settled_minor);
            $currentOutstanding += $unpaid;
            if ($unpaid > 0 && $inv->due_date !== null && $inv->due_date->format('Y-m-d') < $asOfDate) {
                $overdueCount++;
            }
        }

        $projected = $currentOutstanding + $additionalMinor;
        $warnings = [];

        if ($party->credit_limit_minor > 0 && $projected > $party->credit_limit_minor) {
            $warnings[] = "Credit limit exceeded: projected {$projected} > limit {$party->credit_limit_minor}.";
        }
        if ($party->credit_days > 0 && $overdueCount > 0) {
            $warnings[] = "Customer has {$overdueCount} overdue unpaid invoice(s) past credit period ({$party->credit_days} days).";
        }

        $breached = $warnings !== [];
        $mode = $party->credit_control_mode;

        return [
            'allowed' => ! ($breached && $mode === 'BLOCK'),
            'requires_approval' => $breached && $mode === 'REQUIRE_APPROVAL',
            'mode' => $mode,
            'current_outstanding_minor' => $currentOutstanding,
            'projected_exposure_minor' => $projected,
            'credit_limit_minor' => $party->credit_limit_minor,
            'overdue_count' => $overdueCount,
            'warnings' => $warnings,
        ];
    }
}
