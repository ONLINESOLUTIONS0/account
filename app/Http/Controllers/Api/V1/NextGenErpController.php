<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Services\IndAs115ScheduleService;
use App\Domains\Consolidation\Services\ConsolidationService;
use App\Domains\Integrations\Services\DpiAndMessagingService;
use App\Domains\Intelligence\Services\FinanceIntelligenceService;
use App\Domains\Inventory\Services\DistributionAndSchemeService;
use App\Domains\Inventory\Services\LandedCostAndMrpService;
use App\Domains\Organization\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class NextGenErpController extends Controller
{
    public function health(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
            $triggers = DB::table('information_schema.TRIGGERS')
                ->where('TRIGGER_SCHEMA', DB::getDatabaseName())
                ->where('TRIGGER_NAME', 'like', 'trg_%')
                ->count();

            return response()->json([
                'status' => 'ok',
                'timezone' => 'Asia/Kolkata',
                'ist_time' => now('Asia/Kolkata')->toIso8601String(),
                'immutability_triggers' => $triggers,
            ]);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'degraded', 'error' => $e->getMessage()], 503);
        }
    }

    public function dispatchEInvoice(Request $request, int $companyId, int $documentId, DpiAndMessagingService $dpi): JsonResponse
    {
        try {
            return response()->json([
                'data' => $dpi->dispatchEInvoiceViaGateway($companyId, $documentId, $this->actorEmail($request)),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function syncIms(Request $request, int $companyId, DpiAndMessagingService $dpi): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'supplies' => ['required', 'array', 'min:1'],
            'as_of_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $dpi->syncImsSupplies($companyId, (int) $data['branch_id'], $data['supplies'], $data['as_of_date'] ?? null),
        ], 201);
    }

    public function decideIms(Request $request, int $companyId, int $imsActionId, DpiAndMessagingService $dpi): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:ACCEPTED,REJECTED,PENDING']]);

        try {
            return response()->json([
                'data' => $dpi->decideImsInvoice($companyId, $imsActionId, $data['decision'], $this->actorEmail($request)),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function imsAlerts(Request $request, int $companyId, DpiAndMessagingService $dpi): JsonResponse
    {
        return response()->json([
            'data' => $dpi->getImsCutoffRiskAlerts($companyId, (string) $request->query('as_of_date', date('Y-m-d'))),
        ]);
    }

    public function createAaConsent(Request $request, int $companyId, DpiAndMessagingService $dpi): JsonResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'fip_id' => ['required', 'string', 'max:64'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d'],
        ]);

        $consent = $dpi->createAaConsent(
            $companyId,
            (int) $data['bank_account_id'],
            $data['fip_id'],
            $data['date_from'],
            $data['date_to'],
            $this->actorEmail($request),
        );

        return response()->json(['data' => $consent], 201);
    }

    public function activateAaConsent(int $companyId, int $consentId, DpiAndMessagingService $dpi): JsonResponse
    {
        return response()->json(['data' => $dpi->activateAaConsent($companyId, $consentId)]);
    }

    public function fetchAaFeed(Request $request, int $companyId, int $consentId, DpiAndMessagingService $dpi): JsonResponse
    {
        $data = $request->validate(['transactions' => ['required', 'array', 'min:1']]);

        try {
            return response()->json([
                'data' => $dpi->fetchAaFeedAndReconcile($companyId, $consentId, $data['transactions'], $this->actorEmail($request)),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function upiWebhook(Request $request, int $companyId, DpiAndMessagingService $dpi): JsonResponse
    {
        $sig = (string) ($request->header('X-UPI-Signature') ?? $request->header('X-Razorpay-Signature') ?? '');

        try {
            return response()->json([
                'data' => $dpi->handleUpiGatewayWebhook($companyId, $request->getContent(), $sig, $request->all()),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 403);
        }
    }

    public function sendMessage(Request $request, int $companyId, DpiAndMessagingService $dpi): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:WHATSAPP,EMAIL,SMS'],
            'recipient' => ['required', 'string', 'max:180'],
            'template_code' => ['required', 'string', 'max:64'],
            'payload' => ['required', 'array'],
            'related_entity_type' => ['nullable', 'string', 'max:48'],
            'related_entity_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'data' => $dpi->sendOutboundMessage(
                $companyId,
                $data['channel'],
                $data['recipient'],
                $data['template_code'],
                $data['payload'],
                $data['related_entity_type'] ?? null,
                isset($data['related_entity_id']) ? (int) $data['related_entity_id'] : null,
            ),
        ], 201);
    }

    public function createBin(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'rack_code' => ['required', 'string', 'max:32'],
            'bin_code' => ['required', 'string', 'max:32'],
            'capacity_qty' => ['nullable'],
        ]);

        return response()->json([
            'data' => $dist->createBin($companyId, (int) $data['godown_id'], $data['rack_code'], $data['bin_code'], $data['capacity_qty'] ?? '0'),
        ], 201);
    }

    public function assignLotBin(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate(['lot_id' => ['required', 'integer'], 'bin_id' => ['required', 'integer']]);

        return response()->json(['data' => $dist->assignLotToBin($companyId, (int) $data['lot_id'], (int) $data['bin_id'])]);
    }

    public function fefoPick(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required'],
        ]);

        return response()->json([
            'data' => $dist->suggestFefoPick($companyId, (int) $data['godown_id'], (int) $data['item_id'], $data['qty']),
        ]);
    }

    public function createScheme(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:150'],
            'scheme_type' => ['required', 'in:BUY_X_GET_Y,SLAB_DISCOUNT,RATE_DIFF_CLAIM'],
            'min_qty' => ['required'],
            'free_qty' => ['nullable'],
            'discount_bps' => ['nullable', 'integer', 'min:0'],
            'item_id' => ['nullable', 'integer'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $dist->createScheme(
                $companyId,
                $data['code'],
                $data['name'],
                $data['scheme_type'],
                $data['min_qty'],
                $data['free_qty'] ?? '0',
                (int) ($data['discount_bps'] ?? 0),
                isset($data['item_id']) ? (int) $data['item_id'] : null,
                $data['valid_from'],
                $data['valid_to'] ?? null,
            ),
        ], 201);
    }

    public function evaluateSchemes(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'qty' => ['required'],
            'unit_price_minor' => ['required', 'integer', 'min:0'],
            'as_of_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $dist->evaluateSchemes(
                $companyId,
                (int) $data['item_id'],
                $data['qty'],
                (int) $data['unit_price_minor'],
                $data['as_of_date'] ?? date('Y-m-d'),
            ),
        ]);
    }

    public function createRoute(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'route_code' => ['required', 'string', 'max:32'],
            'route_name' => ['required', 'string', 'max:120'],
            'salesman_name' => ['required', 'string', 'max:120'],
            'beat_day' => ['nullable', 'string', 'max:24'],
        ]);

        return response()->json([
            'data' => $dist->createSalesRoute($companyId, (int) $data['branch_id'], $data['route_code'], $data['route_name'], $data['salesman_name'], $data['beat_day'] ?? 'DAILY'),
        ], 201);
    }

    public function recordVisit(Request $request, int $companyId, DistributionAndSchemeService $dist): JsonResponse
    {
        $data = $request->validate([
            'sales_route_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'visit_date' => ['required', 'date_format:Y-m-d'],
            'order_amount_minor' => ['nullable', 'integer', 'min:0'],
            'collection_minor' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'data' => $dist->recordRouteVisit(
                $companyId,
                (int) $data['sales_route_id'],
                (int) $data['party_id'],
                $data['visit_date'],
                (int) ($data['order_amount_minor'] ?? 0),
                (int) ($data['collection_minor'] ?? 0),
                $data['notes'] ?? null,
            ),
        ], 201);
    }

    public function createRevenueSchedule(Request $request, int $companyId, IndAs115ScheduleService $indAs): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'schedule_type' => ['required', 'in:DEFERRED_REVENUE,PREPAID_EXPENSE'],
            'contract_ref' => ['required', 'string', 'max:64'],
            'deferred_account_id' => ['required', 'integer'],
            'recognition_account_id' => ['required', 'integer'],
            'total_amount_minor' => ['required', 'integer', 'min:1'],
            'periods_count' => ['required', 'integer', 'min:1', 'max:120'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'counter_account_id' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'data' => $indAs->createSchedule(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                $data['schedule_type'],
                $data['contract_ref'],
                (int) $data['deferred_account_id'],
                (int) $data['recognition_account_id'],
                (int) $data['total_amount_minor'],
                (int) $data['periods_count'],
                $data['start_date'],
                isset($data['counter_account_id']) ? (int) $data['counter_account_id'] : null,
                $this->actorEmail($request),
            ),
        ], 201);
    }

    public function recognizeRevenueDue(Request $request, int $companyId, int $scheduleId, IndAs115ScheduleService $indAs): JsonResponse
    {
        $data = $request->validate(['as_of_date' => ['required', 'date_format:Y-m-d']]);

        return response()->json([
            'data' => $indAs->recognizeDuePeriods($companyId, $scheduleId, $data['as_of_date'], $this->actorEmail($request)),
        ]);
    }

    public function applyLandedCost(Request $request, int $companyId, LandedCostAndMrpService $erp): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'cost_date' => ['required', 'date_format:Y-m-d'],
            'clearing_account_id' => ['required', 'integer'],
            'total_charge_minor' => ['required', 'integer', 'min:1'],
            'lot_ids' => ['required', 'array', 'min:1'],
            'basis' => ['nullable', 'in:VALUE,QUANTITY'],
        ]);

        return response()->json([
            'data' => $erp->applyLandedCost(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                $data['cost_date'],
                (int) $data['clearing_account_id'],
                (int) $data['total_charge_minor'],
                array_map('intval', $data['lot_ids']),
                $data['basis'] ?? 'VALUE',
                $this->actorEmail($request),
            ),
        ], 201);
    }

    public function runMrp(Request $request, int $companyId, LandedCostAndMrpService $erp): JsonResponse
    {
        $data = $request->validate([
            'run_date' => ['required', 'date_format:Y-m-d'],
            'demands' => ['required', 'array', 'min:1'],
        ]);

        return response()->json(['data' => $erp->runMrpNetting($companyId, $data['run_date'], $data['demands'])], 201);
    }

    public function createGroup(Request $request, ConsolidationService $cons): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:180'],
            'reporting_currency' => ['nullable', 'string', 'size:3'],
        ]);

        try {
            return response()->json(['data' => $cons->createGroup($data['code'], $data['name'], $data['reporting_currency'] ?? 'INR')], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function addGroupMember(Request $request, int $groupId, ConsolidationService $cons): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'role' => ['nullable', 'in:PARENT,SUBSIDIARY'],
            'ownership_bps' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $user = $request->user();
        abort_unless($user && ($user->is_super_admin || $user->companyMemberships()->where('company_id', (int) $data['company_id'])->where('is_active', true)->exists()), 403);

        try {
            $cons->assertUserGroupAccess($groupId, (int) $user->id, (bool) $user->is_super_admin);

            return response()->json([
                'data' => $cons->addMember($groupId, (int) $data['company_id'], $data['role'] ?? 'SUBSIDIARY', (int) ($data['ownership_bps'] ?? 10000)),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 403);
        }
    }

    public function postIntercompany(Request $request, int $groupId, ConsolidationService $cons): JsonResponse
    {
        $data = $request->validate([
            'seller_company_id' => ['required', 'integer'],
            'buyer_company_id' => ['required', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'txn_date' => ['required', 'date_format:Y-m-d'],
            'fy_code' => ['nullable', 'string', 'max:32'],
            'narration' => ['nullable', 'string', 'max:200'],
        ]);

        $user = $request->user();
        $hasSeller = $user && ($user->is_super_admin || $user->companyMemberships()->where('company_id', (int) $data['seller_company_id'])->where('is_active', true)->exists());
        $hasBuyer = $user && ($user->is_super_admin || $user->companyMemberships()->where('company_id', (int) $data['buyer_company_id'])->where('is_active', true)->exists());
        abort_unless($hasSeller && $hasBuyer, 403);

        try {
            $cons->assertUserGroupAccess($groupId, (int) $user->id, (bool) $user->is_super_admin);

            return response()->json([
                'data' => $cons->postIntercompanyTransaction(
                    $groupId,
                    (int) $data['seller_company_id'],
                    (int) $data['buyer_company_id'],
                    (int) $data['amount_minor'],
                    $data['txn_date'],
                    $data['fy_code'] ?? '2026-27',
                    $data['narration'] ?? 'Intercompany Transfer',
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function consolidatedReport(Request $request, int $groupId, ConsolidationService $cons): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        try {
            $cons->assertUserGroupAccess($groupId, (int) $user->id, (bool) $user->is_super_admin);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 403);
        }

        return response()->json([
            'data' => $cons->getConsolidatedStatements($groupId, (string) $request->query('fy_code', '2026-27')),
        ]);
    }

    public function ocrExtract(Request $request, int $companyId, FinanceIntelligenceService $ai): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'raw_text' => ['required', 'string'],
            'source_channel' => ['nullable', 'string', 'max:32'],
            'create_draft_bill' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $ai->extractVendorBillOcr(
                $companyId,
                (int) $data['branch_id'],
                (int) $data['financial_year_id'],
                $data['raw_text'],
                $data['source_channel'] ?? 'UPLOAD',
                (bool) ($data['create_draft_bill'] ?? true),
                $this->actorEmail($request),
            ),
        ], 201);
    }

    public function threeWayMatch(int $companyId, int $documentId, FinanceIntelligenceService $ai): JsonResponse
    {
        return response()->json(['data' => $ai->verifyThreeWayMatch($companyId, $documentId)]);
    }

    public function scanAnomalies(Request $request, int $companyId, FinanceIntelligenceService $ai): JsonResponse
    {
        $asOf = (string) ($request->input('as_of_date') ?? date('Y-m-d'));

        return response()->json(['data' => $ai->scanAnomalies($companyId, $asOf)]);
    }

    public function cashForecast(Request $request, int $companyId, FinanceIntelligenceService $ai): JsonResponse
    {
        return response()->json([
            'data' => $ai->forecastCashFlow13Weeks($companyId, $request->query('start_date')),
        ]);
    }

    public function copilotAsk(Request $request, int $companyId, FinanceIntelligenceService $ai): JsonResponse
    {
        $data = $request->validate([
            'financial_year_id' => ['nullable', 'integer'],
            'question' => ['required', 'string', 'max:400'],
        ]);

        $fyId = (int) ($data['financial_year_id'] ?? Company::query()->findOrFail($companyId)->financialYears()->where('is_active', true)->value('id'));

        return response()->json([
            'data' => $ai->answerCopilotQuery($companyId, $fyId, $data['question']),
        ]);
    }
}
