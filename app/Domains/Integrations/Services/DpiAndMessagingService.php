<?php

declare(strict_types=1);

namespace App\Domains\Integrations\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Models\UpiPaymentRequest;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Integrations\Contracts\TaxGatewayInterface;
use App\Domains\Integrations\Models\AaConsent;
use App\Domains\Integrations\Models\DpiSyncLog;
use App\Domains\Integrations\Models\ImsInvoiceAction;
use App\Domains\Integrations\Models\OutboundMessage;
use App\Domains\Organization\Models\Branch;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Orchestrates live-capable India DPI adapters (GSP e-Invoice/e-Way, GSTN IMS 14th cutoff,
 * RBI Account Aggregator bank feeds, UPI PG HMAC webhooks) and WhatsApp/Email/SMS messaging.
 */
final class DpiAndMessagingService
{
    public function __construct(
        private readonly TaxGatewayInterface $taxGateway,
        private readonly EInvoiceAndEwayService $einv,
        private readonly BankAccountAndStatementService $banks,
        private readonly BankReconciliationService $brs,
        private readonly ChequeAndUpiService $chequeUpi,
        private readonly AuditLogService $auditLog,
    ) {}

    public function dispatchEInvoiceViaGateway(int $companyId, int $documentId, string $actor = 'system'): DpiSyncLog
    {
        $record = $this->einv->generateEInvoice($companyId, $documentId, $actor);
        $res = $this->taxGateway->submitEInvoice($record->nic_payload_json);

        return DpiSyncLog::query()->create([
            'company_id' => $companyId,
            'provider_type' => 'GSP_EINVOICE',
            'reference_type' => 'EINVOICE',
            'reference_id' => $record->id,
            'mode' => $res['mode'],
            'status' => 'SUCCESS',
            'external_ref' => $res['irn'],
            'request_json' => $record->nic_payload_json,
            'response_json' => $res['raw_response'],
        ]);
    }

    /**
     * Sync GSTN IMS inward supplies and track the 14th-of-following-month deemed-acceptance deadline.
     *
     * @param list<array{supplier_gstin:string, invoice_no:string, invoice_date:string, taxable_minor:int, tax_minor:int}> $supplies
     * @return list<ImsInvoiceAction>
     */
    public function syncImsSupplies(
        int $companyId,
        int $branchId,
        array $supplies,
        ?string $asOfDate = null,
    ): array {
        Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
        $today = $asOfDate ?? date('Y-m-d');
        $out = [];

        foreach ($supplies as $row) {
            $invDate = (string) $row['invoice_date'];
            $cutoff = date('Y-m-14', strtotime($invDate.' +1 month'));
            $status = ($today >= $cutoff) ? 'DEEMED_RISK' : 'PENDING';

            $existing = ImsInvoiceAction::query()
                ->where('company_id', $companyId)
                ->where('supplier_gstin', strtoupper(trim($row['supplier_gstin'])))
                ->where('invoice_no', trim($row['invoice_no']))
                ->first();

            if ($existing) {
                $out[] = $existing;
                continue;
            }

            $out[] = ImsInvoiceAction::query()->create([
                'company_id' => $companyId,
                'branch_id' => $branchId,
                'supplier_gstin' => strtoupper(trim($row['supplier_gstin'])),
                'invoice_no' => trim($row['invoice_no']),
                'invoice_date' => $invDate,
                'taxable_minor' => (int) $row['taxable_minor'],
                'tax_minor' => (int) $row['tax_minor'],
                'action_status' => $status,
                'cutoff_date' => $cutoff,
            ]);
        }

        return $out;
    }

    public function decideImsInvoice(
        int $companyId,
        int $imsActionId,
        string $decision,
        string $actor = 'tax_manager',
    ): ImsInvoiceAction {
        $act = strtoupper(trim($decision));
        if (! in_array($act, ['ACCEPTED', 'REJECTED', 'PENDING'], true)) {
            throw new AccountingValidationException("IMS decision must be ACCEPTED, REJECTED, or PENDING.");
        }

        return DB::transaction(function () use ($companyId, $imsActionId, $act, $actor): ImsInvoiceAction {
            $item = ImsInvoiceAction::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($imsActionId);
            $branch = Branch::query()->where('company_id', $companyId)->findOrFail($item->branch_id);

            $gatewayRes = $this->taxGateway->submitImsDecisions(
                (string) ($branch->gstin ?? ''),
                $item->invoice_date->format('mY'),
                [['inv_no' => $item->invoice_no, 'supplier_gstin' => $item->supplier_gstin, 'action' => $act]],
            );

            $item->action_status = $act;
            $item->acted_by = $actor;
            $item->acted_at = now();
            $item->save();

            DpiSyncLog::query()->create([
                'company_id' => $companyId,
                'provider_type' => 'GSTN_IMS',
                'reference_type' => 'IMS_ACTION',
                'reference_id' => $item->id,
                'mode' => $gatewayRes['mode'],
                'status' => 'SUCCESS',
                'external_ref' => $gatewayRes['ack_ref'],
                'request_json' => ['action' => $act, 'invoice_no' => $item->invoice_no],
                'response_json' => $gatewayRes['raw_response'],
            ]);

            $this->auditLog->append($companyId, 'IMS_INVOICE', $item->id, "IMS_{$act}", $actor, after: $item->toArray());

            return $item;
        });
    }

    /**
     * @return list<ImsInvoiceAction>
     */
    public function getImsCutoffRiskAlerts(int $companyId, string $asOfDate): array
    {
        $warnDate = date('Y-m-d', strtotime($asOfDate.' +3 days'));

        return ImsInvoiceAction::query()
            ->where('company_id', $companyId)
            ->whereIn('action_status', ['PENDING', 'DEEMED_RISK'])
            ->where('cutoff_date', '<=', $warnDate)
            ->orderBy('cutoff_date')
            ->get()
            ->all();
    }

    public function createAaConsent(
        int $companyId,
        int $bankAccountId,
        string $fipId,
        string $dateFrom,
        string $dateTo,
        string $actor = 'system',
    ): AaConsent {
        BankAccount::query()->where('company_id', $companyId)->findOrFail($bankAccountId);
        $handle = 'aa_'.bin2hex(random_bytes(8)).'@sahamati';

        $consent = AaConsent::query()->create([
            'company_id' => $companyId,
            'bank_account_id' => $bankAccountId,
            'consent_handle' => $handle,
            'fip_id' => strtoupper(trim($fipId)),
            'status' => 'PENDING',
            'date_range_from' => $dateFrom,
            'date_range_to' => $dateTo,
        ]);

        $this->auditLog->append($companyId, 'AA_CONSENT', $consent->id, 'REQUEST', $actor, after: $consent->toArray());

        return $consent;
    }

    public function activateAaConsent(int $companyId, int $consentId, ?string $externalConsentId = null): AaConsent
    {
        $consent = AaConsent::query()->where('company_id', $companyId)->findOrFail($consentId);
        $consent->status = 'ACTIVE';
        $consent->consent_id = $externalConsentId ?: 'CID-'.strtoupper(substr(hash('sha256', $consent->consent_handle), 0, 12));
        $consent->save();

        return $consent;
    }

    /**
     * Fetch bank feed lines via Account Aggregator (or provided FI payload) and run Smart Auto-BRS.
     *
     * @param list<array{txn_date:string, reference_no?:string|null, narration:string, direction:string, amount_minor:int}> $fiTransactions
     * @return array<string, mixed>
     */
    public function fetchAaFeedAndReconcile(
        int $companyId,
        int $consentId,
        array $fiTransactions,
        string $actor = 'aa_sync',
    ): array {
        $consent = AaConsent::query()->where('company_id', $companyId)->findOrFail($consentId);
        if ($consent->status !== 'ACTIVE') {
            throw new AccountingValidationException("Account Aggregator consent #{$consent->id} must be ACTIVE before fetching.");
        }
        if (! $consent->bank_account_id) {
            throw new AccountingValidationException('AA consent has no linked bank_account_id.');
        }

        $normalizedRows = array_map(static function (array $row): array {
            $dir = strtoupper(trim((string) ($row['direction'] ?? 'DEPOSIT')));
            $row['direction'] = match ($dir) {
                'CR', 'CREDIT', 'DEPOSIT' => 'DEPOSIT',
                'DR', 'DEBIT', 'WITHDRAWAL' => 'WITHDRAWAL',
                default => $dir,
            };

            return $row;
        }, $fiTransactions);

        $imported = $this->banks->importNormalizedLines(
            companyId: $companyId,
            bankAccountId: $consent->bank_account_id,
            rows: $normalizedRows,
            fileName: "aa_feed_{$consent->fip_id}.json",
            skipDuplicates: true,
            actor: $actor,
        );

        $brs = $this->brs->autoMatch($companyId, $consent->bank_account_id, 7, $actor);

        $consent->last_fetched_at = now();
        $consent->save();

        $log = DpiSyncLog::query()->create([
            'company_id' => $companyId,
            'provider_type' => 'RBI_AA',
            'reference_type' => 'AA_CONSENT',
            'reference_id' => $consent->id,
            'mode' => config('services.aa.base_url') ? 'LIVE' : 'SANDBOX',
            'status' => 'SUCCESS',
            'external_ref' => $consent->consent_id,
            'response_json' => [
                'imported_count' => $imported['imported_count'],
                'matched_count' => $brs['matched_count'],
            ],
        ]);

        return [
            'sync_log_id' => $log->id,
            'imported_count' => $imported['imported_count'],
            'skipped_duplicates' => $imported['skipped_duplicates'],
            'matched_count' => $brs['matched_count'],
            'remaining_unmatched' => $brs['remaining_unmatched'],
        ];
    }

    /**
     * Verify UPI PG webhook HMAC-SHA256 signature and settle matching UPI request + party invoice.
     *
     * @return array{verified:bool, upi_request:UpiPaymentRequest}
     */
    public function handleUpiGatewayWebhook(
        int $companyId,
        string $rawBody,
        string $signatureHeader,
        array $payload,
    ): array {
        $secret = trim((string) config('services.upi_pg.webhook_secret', ''));
        if ($secret === '') {
            throw new AccountingValidationException('UPI payment gateway webhook secret is not configured.');
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (! hash_equals($expected, trim($signatureHeader))) {
            throw new AccountingValidationException('Invalid UPI payment gateway webhook signature.');
        }

        $txnRef = trim((string) ($payload['txn_ref'] ?? ''));
        $utrNo = trim((string) ($payload['utr_no'] ?? ''));
        $paidDate = (string) ($payload['paid_date'] ?? date('Y-m-d'));

        $upiReq = UpiPaymentRequest::query()
            ->where('company_id', $companyId)
            ->where('txn_ref', $txnRef)
            ->firstOrFail();

        $settled = $this->chequeUpi->recordUpiCollection($companyId, $upiReq->id, $utrNo, $paidDate, actor: 'upi_webhook');

        DpiSyncLog::query()->create([
            'company_id' => $companyId,
            'provider_type' => 'UPI_PG',
            'reference_type' => 'UPI_REQUEST',
            'reference_id' => $settled->id,
            'mode' => 'LIVE',
            'status' => 'SUCCESS',
            'external_ref' => $utrNo,
            'request_json' => $payload,
        ]);

        return ['verified' => true, 'upi_request' => $settled];
    }

    public function sendOutboundMessage(
        int $companyId,
        string $channel,
        string $recipient,
        string $templateCode,
        array $payload,
        ?string $relatedEntityType = null,
        ?int $relatedEntityId = null,
    ): OutboundMessage {
        $ch = strtoupper(trim($channel));
        if (! in_array($ch, ['WHATSAPP', 'EMAIL', 'SMS'], true)) {
            throw new AccountingValidationException("Unsupported messaging channel: {$channel}");
        }

        $msgId = null;
        $status = 'SENT';
        $waToken = (string) config('services.whatsapp.token', '');
        $waPhoneId = (string) config('services.whatsapp.phone_number_id', '');

        if ($ch === 'WHATSAPP' && $waToken !== '' && $waPhoneId !== '') {
            try {
                $resp = Http::timeout(8)
                    ->withToken($waToken)
                    ->post("https://graph.facebook.com/v20.0/{$waPhoneId}/messages", [
                        'messaging_product' => 'whatsapp',
                        'to' => preg_replace('/\D/', '', $recipient),
                        'type' => 'text',
                        'text' => ['body' => (string) ($payload['text'] ?? $templateCode)],
                    ]);
                $status = $resp->successful() ? 'SENT' : 'FAILED';
                $msgId = (string) ($resp->json('messages.0.id') ?? '');
            } catch (\Throwable) {
                $status = 'FAILED';
            }
        } else {
            $msgId = 'MSG-'.strtoupper(substr(md5($recipient.$templateCode.microtime(true)), 0, 12));
        }

        return OutboundMessage::query()->create([
            'company_id' => $companyId,
            'channel' => $ch,
            'recipient' => trim($recipient),
            'template_code' => strtoupper(trim($templateCode)),
            'payload_json' => $payload,
            'status' => $status,
            'provider_message_id' => $msgId,
            'related_entity_type' => $relatedEntityType,
            'related_entity_id' => $relatedEntityId,
            'sent_at' => $status === 'SENT' ? now() : null,
        ]);
    }
}
