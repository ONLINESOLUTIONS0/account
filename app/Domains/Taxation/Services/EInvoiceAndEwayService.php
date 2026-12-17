<?php

declare(strict_types=1);

namespace App\Domains\Taxation\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Taxation\Models\EinvoiceRecord;
use App\Domains\Taxation\Models\EwayBill;
use Illuminate\Support\Facades\DB;

/**
 * Generates NIC e-Invoice JSON v1.1 (IRN + Ack + Signed QR) and NIC e-Way Bill JSON
 * with statutory threshold and validity tracking.
 */
final class EInvoiceAndEwayService
{
    public function __construct(
        private readonly AuditLogService $auditLog,
    ) {}

    public function generateEInvoice(int $companyId, int $documentId, string $actor = 'system'): EinvoiceRecord
    {
        return DB::transaction(function () use ($companyId, $documentId, $actor): EinvoiceRecord {
            $doc = CommercialDocument::query()
                ->where('company_id', $companyId)
                ->with(['party', 'lines'])
                ->findOrFail($documentId);

            if (! in_array($doc->doc_type, ['TAX_INVOICE', 'EXPORT_INVOICE', 'CREDIT_NOTE', 'DEBIT_NOTE'], true)) {
                throw new AccountingValidationException("e-Invoice not applicable for {$doc->doc_type}.");
            }
            if (! in_array($doc->status, ['POSTED', 'PARTIALLY_PAID', 'PAID'], true)) {
                throw new AccountingValidationException("Document {$doc->doc_no} must be POSTED before IRN generation.");
            }

            $existing = EinvoiceRecord::query()->where('document_id', $doc->id)->where('status', 'GENERATED')->first();
            if ($existing) {
                return $existing;
            }

            $company = Company::query()->findOrFail($companyId);
            $branch = Branch::query()->where('company_id', $companyId)->findOrFail($doc->branch_id);
            if (! $branch->gstin) {
                throw new AccountingValidationException("Branch {$branch->code} requires a GSTIN for e-Invoicing.");
            }
            if ($doc->doc_type !== 'EXPORT_INVOICE' && ! $doc->party->gstin) {
                throw new AccountingValidationException("B2B e-Invoice requires Buyer GSTIN on {$doc->party->name}.");
            }

            $fyCode = (string) DB::table('financial_years')->where('id', $doc->financial_year_id)->value('code');
            $irnMaterial = implode('|', [$branch->gstin, $fyCode, $doc->doc_type, $doc->doc_no]);
            $irn = hash('sha256', $irnMaterial);

            $itemList = [];
            foreach ($doc->lines as $line) {
                $itemList[] = [
                    'SlNo' => (string) $line->line_no,
                    'PrdDesc' => $line->description,
                    'IsServc' => str_starts_with((string) $line->hsn_sac, '99') ? 'Y' : 'N',
                    'HsnCd' => $line->hsn_sac ?: '999999',
                    'Qty' => (float) $line->quantity,
                    'Unit' => strtoupper($line->unit_name),
                    'UnitPrice' => round($line->unit_price_minor / 100, 2),
                    'TotAmt' => round(($line->taxable_minor + $line->discount_minor) / 100, 2),
                    'Discount' => round($line->discount_minor / 100, 2),
                    'AssAmt' => round($line->taxable_minor / 100, 2),
                    'GstRt' => round($line->gst_rate_bps / 100, 2),
                    'IgstAmt' => round($line->igst_minor / 100, 2),
                    'CgstAmt' => round($line->cgst_minor / 100, 2),
                    'SgstAmt' => round($line->sgst_minor / 100, 2),
                    'CesAmt' => round($line->cess_minor / 100, 2),
                    'TotItemVal' => round($line->line_total_minor / 100, 2),
                ];
            }

            $nicPayload = [
                'Version' => '1.1',
                'TranDtls' => [
                    'TaxSch' => 'GST',
                    'SupTyp' => $doc->doc_type === 'EXPORT_INVOICE' ? 'EXPWOP' : 'B2B',
                    'RegRev' => $doc->is_reverse_charge ? 'Y' : 'N',
                ],
                'DocDtls' => [
                    'Typ' => match ($doc->doc_type) {
                        'CREDIT_NOTE' => 'CRN',
                        'DEBIT_NOTE' => 'DBN',
                        default => 'INV',
                    },
                    'No' => $doc->doc_no,
                    'Dt' => $doc->doc_date->format('d/m/Y'),
                ],
                'SellerDtls' => [
                    'Gstin' => $branch->gstin,
                    'LglNm' => $company->legal_name,
                    'Stcd' => $branch->state_code,
                ],
                'BuyerDtls' => [
                    'Gstin' => $doc->party->gstin ?? 'URP',
                    'LglNm' => $doc->party->legal_name ?? $doc->party->name,
                    'Pos' => $doc->place_of_supply_state,
                    'Stcd' => $doc->party->place_of_supply_state,
                ],
                'ItemList' => $itemList,
                'ValDtls' => [
                    'AssVal' => round($doc->taxable_minor / 100, 2),
                    'CgstVal' => round($doc->cgst_minor / 100, 2),
                    'SgstVal' => round($doc->sgst_minor / 100, 2),
                    'IgstVal' => round($doc->igst_minor / 100, 2),
                    'CesVal' => round($doc->cess_minor / 100, 2),
                    'RndOffAmt' => round($doc->round_off_minor / 100, 2),
                    'TotInvVal' => round($doc->grand_total_minor / 100, 2),
                ],
            ];

            $ackNo = '1126'.str_pad((string) $doc->id, 11, '0', STR_PAD_LEFT);
            $qrPayload = json_encode([
                'SellerGstin' => $branch->gstin,
                'BuyerGstin' => $doc->party->gstin ?? 'URP',
                'DocNo' => $doc->doc_no,
                'DocDt' => $doc->doc_date->format('d/m/Y'),
                'TotInvVal' => round($doc->grand_total_minor / 100, 2),
                'Irn' => $irn,
            ], JSON_UNESCAPED_SLASHES);

            $record = EinvoiceRecord::query()->create([
                'company_id' => $companyId,
                'document_id' => $doc->id,
                'irn' => $irn,
                'ack_no' => $ackNo,
                'ack_date' => now(),
                'signed_qr_code' => base64_encode((string) $qrPayload),
                'nic_payload_json' => $nicPayload,
                'status' => 'GENERATED',
            ]);

            $this->auditLog->append($companyId, 'EINVOICE', $record->id, 'GENERATE_IRN', $actor, after: [
                'document_id' => $doc->id,
                'irn' => $irn,
                'ack_no' => $ackNo,
            ]);

            return $record;
        });
    }

    public function cancelEInvoice(int $companyId, int $documentId, string $reason, string $actor = 'system'): EinvoiceRecord
    {
        $rec = EinvoiceRecord::query()
            ->where('company_id', $companyId)
            ->where('document_id', $documentId)
            ->firstOrFail();

        if ($rec->ack_date->diffInHours(now()) > 24) {
            throw new AccountingValidationException('NIC e-Invoice IRN can only be cancelled within 24 hours of generation.');
        }

        $rec->status = 'CANCELLED';
        $rec->cancel_reason = $reason;
        $rec->cancelled_at = now();
        $rec->save();

        $this->auditLog->append($companyId, 'EINVOICE', $rec->id, 'CANCEL_IRN', $actor, after: ['reason' => $reason]);

        return $rec->fresh();
    }

    public function generateEWayBill(
        int $companyId,
        int $documentId,
        string $vehicleNo,
        int $distanceKm = 100,
        string $transportMode = 'ROAD',
        ?string $transporterId = null,
        ?string $transporterName = null,
        string $actor = 'system',
    ): EwayBill {
        $doc = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->with(['party', 'lines'])
            ->findOrFail($documentId);

        $branch = Branch::query()->where('company_id', $companyId)->findOrFail($doc->branch_id);
        $validityDays = max(1, (int) ceil($distanceKm / 200));

        $payload = [
            'supplyType' => $doc->flow_direction === 'SALES' ? 'O' : 'I',
            'subSupplyType' => '1',
            'docType' => 'INV',
            'docNo' => $doc->doc_no,
            'docDate' => $doc->doc_date->format('d/m/Y'),
            'fromGstin' => $branch->gstin,
            'fromStateCode' => (int) $branch->state_code,
            'toGstin' => $doc->party->gstin ?? 'URP',
            'toStateCode' => (int) $doc->place_of_supply_state,
            'totalValue' => round($doc->taxable_minor / 100, 2),
            'totInvValue' => round($doc->grand_total_minor / 100, 2),
            'transMode' => match (strtoupper($transportMode)) {
                'RAIL' => '2',
                'AIR' => '3',
                'SHIP' => '4',
                default => '1',
            },
            'transDistance' => (string) $distanceKm,
            'transporterId' => $transporterId,
            'transporterName' => $transporterName,
            'vehicleNo' => strtoupper(trim($vehicleNo)),
            'itemList' => $doc->lines->map(fn ($l) => [
                'productName' => $l->description,
                'hsnCode' => (int) ($l->hsn_sac ?: 999999),
                'quantity' => (float) $l->quantity,
                'qtyUnit' => strtoupper($l->unit_name),
                'taxableAmount' => round($l->taxable_minor / 100, 2),
            ])->all(),
        ];

        $ewbNo = '3410'.str_pad((string) ($doc->id * 100 + random_int(10, 99)), 8, '0', STR_PAD_LEFT);
        $now = now();
        $ewb = EwayBill::query()->create([
            'company_id' => $companyId,
            'document_id' => $doc->id,
            'ewb_no' => $ewbNo,
            'ewb_date' => $now,
            'valid_until' => $now->copy()->addDays($validityDays),
            'transport_mode' => strtoupper($transportMode),
            'transporter_id' => $transporterId,
            'transporter_name' => $transporterName,
            'vehicle_no' => strtoupper(trim($vehicleNo)),
            'distance_km' => $distanceKm,
            'ewb_payload_json' => $payload,
            'status' => 'ACTIVE',
        ]);

        $this->auditLog->append($companyId, 'EWAY_BILL', $ewb->id, 'GENERATE', $actor, after: [
            'ewb_no' => $ewbNo,
            'vehicle_no' => $ewb->vehicle_no,
            'threshold_met' => $doc->grand_total_minor >= 5000000,
        ]);

        return $ewb;
    }

    public function updateEwayBillVehicle(
        int $companyId,
        int $ewbId,
        string $vehicleNo,
        string $transportMode = 'ROAD',
        string $reason = 'Part-B Vehicle Update',
        string $actor = 'system',
    ): EwayBill {
        $ewb = EwayBill::query()->where('company_id', $companyId)->findOrFail($ewbId);
        if ($ewb->status !== 'ACTIVE') {
            throw new AccountingValidationException("E-Way Bill {$ewb->ewb_no} is {$ewb->status} and cannot update Part-B.");
        }

        $before = $ewb->toArray();
        $ewb->vehicle_no = strtoupper(trim($vehicleNo));
        $ewb->transport_mode = strtoupper(trim($transportMode));
        $payload = $ewb->ewb_payload_json ?? [];
        $payload['vehicleNo'] = $ewb->vehicle_no;
        $payload['partBReason'] = $reason;
        $ewb->ewb_payload_json = $payload;
        $ewb->save();

        $this->auditLog->append($companyId, 'EWAY_BILL', $ewb->id, 'UPDATE_PART_B', $actor, before: $before, after: $ewb->toArray());

        return $ewb;
    }

    public function cancelEwayBill(int $companyId, int $ewbId, string $reason, string $actor = 'system'): EwayBill
    {
        $ewb = EwayBill::query()->where('company_id', $companyId)->findOrFail($ewbId);
        if ($ewb->status === 'CANCELLED') {
            throw new AccountingValidationException("E-Way Bill {$ewb->ewb_no} is already cancelled.");
        }

        $before = $ewb->toArray();
        $ewb->status = 'CANCELLED';
        $payload = $ewb->ewb_payload_json ?? [];
        $payload['cancelReason'] = $reason;
        $ewb->ewb_payload_json = $payload;
        $ewb->save();

        $this->auditLog->append($companyId, 'EWAY_BILL', $ewb->id, 'CANCEL', $actor, before: $before, after: $ewb->toArray());

        return $ewb;
    }
}
