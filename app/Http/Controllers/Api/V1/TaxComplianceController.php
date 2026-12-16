<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxComplianceController extends Controller
{
    public function gstr1(Request $request, int $companyId, GstReturnService $gst): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
            'return_period' => ['required', 'string', 'size:6'],
        ]);

        return response()->json([
            'data' => $gst->generateGstr1($companyId, (int) $data['branch_id'], $data['from_date'], $data['to_date'], $data['return_period']),
        ]);
    }

    public function gstr3b(Request $request, int $companyId, GstReturnService $gst): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
            'return_period' => ['required', 'string', 'size:6'],
        ]);

        return response()->json([
            'data' => $gst->generateGstr3b($companyId, (int) $data['branch_id'], $data['from_date'], $data['to_date'], $data['return_period']),
        ]);
    }

    public function importGstr2b(Request $request, int $companyId, GstReturnService $gst): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'return_period' => ['required', 'string', 'size:6'],
            'entries' => ['required', 'array', 'min:1'],
        ]);

        return response()->json([
            'data' => $gst->importGstr2b($companyId, (int) $data['branch_id'], $data['return_period'], $data['entries']),
        ], 201);
    }

    public function reconcileGstr2b(Request $request, int $companyId, GstReturnService $gst): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'return_period' => ['required', 'string', 'size:6'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $gst->reconcileGstr2b($companyId, (int) $data['branch_id'], $data['return_period'], $data['from_date'], $data['to_date']),
        ]);
    }

    public function generateEInvoice(Request $request, int $companyId, int $documentId, EInvoiceAndEwayService $einv): JsonResponse
    {
        try {
            return response()->json([
                'data' => $einv->generateEInvoice($companyId, $documentId, $this->actorEmail($request)),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function generateEWayBill(Request $request, int $companyId, int $documentId, EInvoiceAndEwayService $einv): JsonResponse
    {
        $data = $request->validate([
            'vehicle_no' => ['required', 'string', 'max:32'],
            'distance_km' => ['nullable', 'integer', 'min:1'],
            'transport_mode' => ['nullable', 'in:ROAD,RAIL,AIR,SHIP'],
            'transporter_id' => ['nullable', 'string'],
            'transporter_name' => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => $einv->generateEWayBill(
                $companyId,
                $documentId,
                $data['vehicle_no'],
                (int) ($data['distance_km'] ?? 100),
                $data['transport_mode'] ?? 'ROAD',
                $data['transporter_id'] ?? null,
                $data['transporter_name'] ?? null,
                actor: $this->actorEmail($request),
            ),
        ], 201);
    }

    public function deductTds(Request $request, int $companyId, TdsTcsService $tds): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'section_code' => ['required', 'string'],
            'gross_amount_minor' => ['required', 'integer', 'min:1'],
            'deduction_date' => ['required', 'date_format:Y-m-d'],
            'document_id' => ['nullable', 'integer'],
            'enforce_thresholds' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $tds->deductTdsOrCollectTcs(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                (int) $data['party_id'],
                $data['section_code'],
                (int) $data['gross_amount_minor'],
                $data['deduction_date'],
                isset($data['document_id']) ? (int) $data['document_id'] : null,
                (bool) ($data['enforce_thresholds'] ?? true),
                actor: $this->actorEmail($request),
            ),
        ], 201);
    }

    public function payTdsChallan(Request $request, int $companyId, TdsTcsService $tds): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'challan_no' => ['required', 'string'],
            'bsr_code' => ['required', 'string'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'section_code' => ['required', 'string'],
            'tds_entry_ids' => ['required', 'array', 'min:1'],
            'bank_account_id' => ['required', 'integer'],
            'interest_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        return response()->json([
            'data' => $tds->recordChallanPayment(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                $data['challan_no'],
                $data['bsr_code'],
                $data['payment_date'],
                $data['section_code'],
                $data['tds_entry_ids'],
                (int) $data['bank_account_id'],
                (int) ($data['interest_minor'] ?? 0),
                actor: $this->actorEmail($request),
            ),
        ], 201);
    }

    public function form26q(Request $request, int $companyId, TdsTcsService $tds): JsonResponse
    {
        return response()->json([
            'data' => $tds->generateForm26qSummary(
                $companyId,
                (int) $request->query('financial_year_id'),
                (string) $request->query('quarter', 'Q1'),
            ),
        ]);
    }

    public function clause44(Request $request, int $companyId, TdsTcsService $tds): JsonResponse
    {
        return response()->json([
            'data' => $tds->getTaxAuditClause44Report($companyId, (int) $request->query('financial_year_id')),
        ]);
    }
}
