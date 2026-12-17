<?php

declare(strict_types=1);

namespace App\Domains\Parties\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Models\PartyPortalToken;
use App\Domains\Parties\Models\RecurringTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Handles scheduled recurring invoices/vouchers and the Customer/Vendor Self-Service Portal.
 */
final class RecurringAndPortalService
{
    public function __construct(
        private readonly CommercialPipelineService $pipeline,
        private readonly LedgerService $ledger,
    ) {}

    public function createTemplate(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $templateType,
        string $code,
        string $name,
        string $frequency,
        string $startDate,
        array $payload,
        ?int $partyId = null,
        ?string $endDate = null,
        bool $autoPost = true,
    ): RecurringTemplate {
        Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
        FinancialYear::query()->where('company_id', $companyId)->findOrFail($financialYearId);
        if ($partyId !== null) {
            Party::query()->where('company_id', $companyId)->findOrFail($partyId);
        }
        foreach (($payload['lines'] ?? []) as $line) {
            if (! empty($line['account_id'])) {
                Account::query()->where('company_id', $companyId)->findOrFail((int) $line['account_id']);
            }
        }

        return RecurringTemplate::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'financial_year_id' => $financialYearId,
            'party_id' => $partyId,
            'template_type' => strtoupper(trim($templateType)),
            'code' => strtoupper(trim($code)),
            'name' => trim($name),
            'frequency' => strtoupper(trim($frequency)),
            'start_date' => $startDate,
            'next_run_date' => $startDate,
            'end_date' => $endDate,
            'auto_post' => $autoPost,
            'payload_json' => $payload,
            'is_active' => true,
        ]);
    }

    /**
     * Execute all active recurring templates due on or before $runDate.
     *
     * @return list<array{template_id:int, run_date:string, created_type:string, created_id:int}>
     */
    public function processDueTemplates(int $companyId, string $runDate, string $actor = 'scheduler'): array
    {
        return DB::transaction(function () use ($companyId, $runDate, $actor): array {
            $templates = RecurringTemplate::query()
                ->where('company_id', $companyId)
                ->where('is_active', true)
                ->where('next_run_date', '<=', $runDate)
                ->lockForUpdate()
                ->get();

            $generated = [];
            foreach ($templates as $tpl) {
                $currDate = $tpl->next_run_date->format('Y-m-d');
                if ($tpl->end_date !== null && $currDate > $tpl->end_date->format('Y-m-d')) {
                    $tpl->is_active = false;
                    $tpl->save();
                    continue;
                }

                $payload = $tpl->payload_json;
                if ($tpl->template_type === 'TAX_INVOICE') {
                    $doc = $this->pipeline->createDocument(
                        companyId: $companyId,
                        branchId: $tpl->branch_id,
                        financialYearId: $tpl->financial_year_id,
                        partyId: (int) $tpl->party_id,
                        docType: 'TAX_INVOICE',
                        docDate: $currDate,
                        lines: $payload['lines'],
                        notes: $payload['notes'] ?? "Recurring: {$tpl->name}",
                        postImmediately: $tpl->auto_post,
                        actor: $actor,
                    );
                    $generated[] = ['template_id' => $tpl->id, 'run_date' => $currDate, 'created_type' => 'TAX_INVOICE', 'created_id' => $doc->id];
                } else {
                    $lines = array_map(
                        fn (array $l) => new VoucherLineData((int) $l['account_id'], $l['entry_type'], (int) $l['amount_minor']),
                        $payload['lines'],
                    );
                    $voucher = $this->ledger->createVoucher(
                        companyId: $companyId,
                        branchId: $tpl->branch_id,
                        financialYearId: $tpl->financial_year_id,
                        voucherType: $tpl->template_type,
                        voucherDate: $currDate,
                        lines: $lines,
                        narration: $payload['narration'] ?? "Recurring: {$tpl->name}",
                        postImmediately: $tpl->auto_post,
                        actor: $actor,
                    );
                    $generated[] = ['template_id' => $tpl->id, 'run_date' => $currDate, 'created_type' => $tpl->template_type, 'created_id' => $voucher->id];
                }

                $nextDate = $this->advanceDate($currDate, $tpl->frequency);
                $tpl->next_run_date = $nextDate;
                $tpl->last_run_at = now();
                if ($tpl->end_date !== null && $nextDate > $tpl->end_date->format('Y-m-d')) {
                    $tpl->is_active = false;
                }
                $tpl->save();
            }

            return $generated;
        });
    }

    public function getPortalOverview(string $plainToken): array
    {
        $tokenRec = $this->resolveToken($plainToken);
        $party = $tokenRec->party;

        $docs = CommercialDocument::query()
            ->where('company_id', $tokenRec->company_id)
            ->where('party_id', $party->id)
            ->with('lines')
            ->orderByDesc('doc_date')
            ->get();

        $outstanding = 0;
        foreach ($docs as $d) {
            if (in_array($d->status, ['POSTED', 'PARTIALLY_PAID'], true)) {
                $outstanding += max(0, $d->grand_total_minor - $d->settled_minor);
            }
        }

        return [
            'party' => $party,
            'outstanding_minor' => $outstanding,
            'can_accept_quotes' => (bool) $tokenRec->can_accept_quotes,
            'documents' => $docs,
        ];
    }

    public function respondToQuote(string $plainToken, int $quoteId, string $decision): CommercialDocument
    {
        $tokenRec = $this->resolveToken($plainToken);
        if (! $tokenRec->can_accept_quotes) {
            throw new AccountingValidationException('This portal token is read-only.');
        }

        $choice = strtoupper(trim($decision));
        if (! in_array($choice, ['ACCEPTED', 'REJECTED'], true)) {
            throw new AccountingValidationException("decision must be 'ACCEPTED' or 'REJECTED'.");
        }

        $quote = CommercialDocument::query()
            ->where('company_id', $tokenRec->company_id)
            ->where('party_id', $tokenRec->party_id)
            ->where('doc_type', 'QUOTE')
            ->findOrFail($quoteId);

        $quote->portal_status = $choice;
        if ($choice === 'REJECTED') {
            $quote->status = 'REJECTED';
        }
        $quote->save();

        return $quote->fresh('lines');
    }

    private function resolveToken(string $plainToken): PartyPortalToken
    {
        $hash = hash('sha256', trim($plainToken));
        $rec = PartyPortalToken::query()
            ->where('token_hash', $hash)
            ->where('is_active', true)
            ->with('party')
            ->first();

        if (! $rec || ($rec->expires_at !== null && $rec->expires_at->isPast())) {
            throw new AccountingValidationException('Invalid or expired portal token.');
        }

        $rec->last_used_at = now();
        $rec->save();

        return $rec;
    }

    private function advanceDate(string $date, string $frequency): string
    {
        $step = match ($frequency) {
            'DAILY' => '+1 day',
            'WEEKLY' => '+1 week',
            'MONTHLY' => '+1 month',
            'QUARTERLY' => '+3 months',
            'YEARLY' => '+1 year',
            default => throw new AccountingValidationException("Unsupported frequency: {$frequency}"),
        };

        return date('Y-m-d', strtotime($date." {$step}"));
    }
}
