<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\InterestService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Parties\Services\RecurringAndPortalService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PartyPipelineController extends Controller
{
    public function listParties(int $companyId): JsonResponse
    {
        return response()->json([
            'data' => Party::query()->where('company_id', $companyId)->with(['account', 'addresses'])->orderBy('code')->get(),
        ]);
    }

    public function createParty(Request $request, int $companyId, PartyService $parties): JsonResponse
    {
        $data = $request->validate([
            'party_type' => ['required', 'in:CUSTOMER,VENDOR,BOTH'],
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:200'],
            'gstin' => ['nullable', 'string', 'max:20'],
            'pan' => ['nullable', 'string', 'max:20'],
            'gst_registration_type' => ['nullable', 'in:REGULAR,COMPOSITION,UNREGISTERED,CONSUMER,SEZ,EXPORT'],
            'place_of_supply_state' => ['nullable', 'string', 'max:10'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:32'],
            'credit_limit_minor' => ['nullable', 'integer', 'min:0'],
            'credit_days' => ['nullable', 'integer', 'min:0'],
            'credit_control_mode' => ['nullable', 'in:NONE,WARN,BLOCK,REQUIRE_APPROVAL'],
            'interest_rate_bps' => ['nullable', 'integer', 'min:0'],
            'interest_method' => ['nullable', 'in:NONE,SIMPLE,COMPOUND_MONTHLY'],
            'grace_days' => ['nullable', 'integer', 'min:0'],
            'is_msme' => ['nullable', 'boolean'],
            'msme_type' => ['nullable', 'in:NONE,MICRO,SMALL,MEDIUM'],
            'udyam_number' => ['nullable', 'string', 'max:40'],
            'salesman_code' => ['nullable', 'string', 'max:48'],
            'route_name' => ['nullable', 'string', 'max:100'],
            'addresses' => ['nullable', 'array'],
        ]);

        try {
            $party = $parties->createParty(
                companyId: $companyId,
                partyType: $data['party_type'],
                code: $data['code'],
                name: $data['name'],
                gstin: $data['gstin'] ?? null,
                pan: $data['pan'] ?? null,
                gstRegistrationType: $data['gst_registration_type'] ?? 'REGULAR',
                placeOfSupplyState: $data['place_of_supply_state'] ?? null,
                email: $data['email'] ?? null,
                phone: $data['phone'] ?? null,
                creditLimitMinor: (int) ($data['credit_limit_minor'] ?? 0),
                creditDays: (int) ($data['credit_days'] ?? 0),
                creditControlMode: $data['credit_control_mode'] ?? 'WARN',
                interestRateBps: (int) ($data['interest_rate_bps'] ?? 0),
                interestMethod: $data['interest_method'] ?? 'NONE',
                graceDays: (int) ($data['grace_days'] ?? 0),
                isMsme: (bool) ($data['is_msme'] ?? false),
                msmeType: $data['msme_type'] ?? 'NONE',
                udyamNumber: $data['udyam_number'] ?? null,
                salesmanCode: $data['salesman_code'] ?? null,
                routeName: $data['route_name'] ?? null,
                addresses: $data['addresses'] ?? [],
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $party], 201);
    }

    public function listDocuments(Request $request, int $companyId): JsonResponse
    {
        $query = CommercialDocument::query()
            ->where('company_id', $companyId)
            ->with(['party', 'lines'])
            ->orderByDesc('doc_date')
            ->orderByDesc('id');

        if ($request->query('doc_type')) {
            $query->where('doc_type', strtoupper((string) $request->query('doc_type')));
        }

        return response()->json(['data' => $query->get()]);
    }

    public function createDocument(Request $request, int $companyId, CommercialPipelineService $pipeline): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'doc_type' => ['required', 'string'],
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'acceptance_date' => ['nullable', 'date_format:Y-m-d'],
            'place_of_supply_state' => ['nullable', 'string', 'max:10'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'is_reverse_charge' => ['nullable', 'boolean'],
            'is_tax_inclusive' => ['nullable', 'boolean'],
            'post_immediately' => ['nullable', 'boolean'],
            'credit_override_by' => ['nullable', 'string'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.account_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:300'],
            'lines.*.quantity' => ['required'],
            'lines.*.unit_price_minor' => ['required', 'integer', 'min:0'],
            'lines.*.gst_rate_bps' => ['nullable', 'integer', 'min:0'],
            'lines.*.discount_bps' => ['nullable', 'integer', 'min:0'],
            'lines.*.hsn_sac' => ['nullable', 'string', 'max:16'],
        ]);

        try {
            $doc = $pipeline->createDocument(
                companyId: $companyId,
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                partyId: (int) $data['party_id'],
                docType: $data['doc_type'],
                docDate: $data['doc_date'],
                lines: $data['lines'],
                dueDate: $data['due_date'] ?? null,
                acceptanceDate: $data['acceptance_date'] ?? null,
                placeOfSupplyState: $data['place_of_supply_state'] ?? null,
                referenceNo: $data['reference_no'] ?? null,
                isReverseCharge: (bool) ($data['is_reverse_charge'] ?? false),
                isTaxInclusive: (bool) ($data['is_tax_inclusive'] ?? false),
                postImmediately: (bool) ($data['post_immediately'] ?? false),
                creditOverrideBy: $data['credit_override_by'] ?? null,
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $doc], 201);
    }

    public function convertDocument(Request $request, int $companyId, int $documentId, CommercialPipelineService $pipeline): JsonResponse
    {
        $data = $request->validate([
            'target_doc_type' => ['required', 'string'],
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'post_immediately' => ['nullable', 'boolean'],
            'credit_override_by' => ['nullable', 'string'],
        ]);

        try {
            $doc = $pipeline->convertDocument(
                companyId: $companyId,
                sourceDocumentId: $documentId,
                targetDocType: $data['target_doc_type'],
                docDate: $data['doc_date'],
                postImmediately: (bool) ($data['post_immediately'] ?? false),
                creditOverrideBy: $data['credit_override_by'] ?? null,
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $doc], 201);
    }

    public function postDocument(Request $request, int $companyId, int $documentId, CommercialPipelineService $pipeline): JsonResponse
    {
        try {
            $doc = $pipeline->postDocument(
                companyId: $companyId,
                documentId: $documentId,
                creditOverrideBy: $request->input('credit_override_by'),
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $doc]);
    }

    public function settleBills(Request $request, int $companyId, BillSettlementService $settlements): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'cash_or_bank_account_id' => ['required', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'settlement_date' => ['required', 'date_format:Y-m-d'],
            'direction' => ['required', 'in:RECEIPT,PAYMENT'],
            'auto_allocate_fifo' => ['nullable', 'boolean'],
            'allocations' => ['nullable', 'array'],
            'narration' => ['nullable', 'string'],
        ]);

        try {
            $res = $settlements->recordPartyReceiptOrPayment(
                companyId: $companyId,
                branchId: (int) $data['branch_id'],
                financialYearId: (int) $data['financial_year_id'],
                partyId: (int) $data['party_id'],
                cashOrBankAccountId: (int) $data['cash_or_bank_account_id'],
                amountMinor: (int) $data['amount_minor'],
                settlementDate: $data['settlement_date'],
                direction: $data['direction'],
                allocations: $data['allocations'] ?? [],
                autoAllocateFifo: (bool) ($data['auto_allocate_fifo'] ?? true),
                narration: $data['narration'] ?? '',
                actor: $this->actorEmail($request),
            );
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['data' => $res], 201);
    }

    public function aging(Request $request, int $companyId, BillSettlementService $settlements): JsonResponse
    {
        return response()->json([
            'data' => $settlements->getAgingReport(
                companyId: $companyId,
                partyType: (string) $request->query('party_type', 'CUSTOMER'),
                asOfDate: $request->query('as_of_date'),
            ),
        ]);
    }

    public function msmeCompliance(Request $request, int $companyId, BillSettlementService $settlements): JsonResponse
    {
        return response()->json([
            'data' => $settlements->getMsmePayablesCompliance(
                companyId: $companyId,
                asOfDate: $request->query('as_of_date'),
            ),
        ]);
    }

    public function calculateInterest(Request $request, int $companyId, int $partyId, InterestService $interest): JsonResponse
    {
        $data = $request->validate([
            'as_of_date' => ['required', 'date_format:Y-m-d'],
            'post_to_ledger' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $interest->calculateForParty(
                companyId: $companyId,
                partyId: $partyId,
                asOfDate: $data['as_of_date'],
                postToLedger: (bool) ($data['post_to_ledger'] ?? false),
                actor: $this->actorEmail($request),
            ),
        ]);
    }

    public function issuePortalToken(Request $request, int $companyId, int $partyId, PartyService $parties): JsonResponse
    {
        $res = $parties->issuePortalToken($companyId, $partyId, actor: $this->actorEmail($request));

        return response()->json(['data' => ['token' => $res['token'], 'expires_at' => $res['record']->expires_at]], 201);
    }

    public function portalOverview(string $token, RecurringAndPortalService $portal): JsonResponse
    {
        try {
            return response()->json(['data' => $portal->getPortalOverview($token)]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 404);
        }
    }

    public function portalRespondQuote(Request $request, string $token, int $quoteId, RecurringAndPortalService $portal): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:ACCEPTED,REJECTED']]);
        try {
            return response()->json(['data' => $portal->respondToQuote($token, $quoteId, $data['decision'])]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }
}
