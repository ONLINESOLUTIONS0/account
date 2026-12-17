<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Services\IndAs115ScheduleService;
use App\Domains\Consolidation\Services\ConsolidationService;
use App\Domains\Integrations\Services\DpiAndMessagingService;
use App\Domains\Intelligence\Services\FinanceIntelligenceService;
use App\Domains\Inventory\Services\DistributionAndSchemeService;
use App\Domains\Inventory\Services\LandedCostAndMrpService;
use App\Domains\Organization\Models\CompanyUser;
use App\Http\Controllers\Controller;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Handles web-session Inertia mutations for Phase 10–11 Next-Gen Pro ERP modules
 * (Distribution/FEFO/Schemes, AI Intelligence/IMS, Consolidation & Ind AS 115/MRP).
 */
final class NextGenWebController extends Controller
{
    public function decideIms(Request $request, TenantContext $ctx, DpiAndMessagingService $dpi): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'ims_action_id' => ['required', 'integer'],
            'decision' => ['required', 'in:ACCEPTED,REJECTED,PENDING'],
        ]);

        try {
            $ims = $dpi->decideImsInvoice(
                companyId: $company->id,
                imsActionId: (int) $data['ims_action_id'],
                decision: $data['decision'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "IMS {$ims->invoice_no} marked {$ims->action_status}.");
        } catch (AccountingException $e) {
            return back()->withErrors(['ims' => $e->getMessage()]);
        }
    }

    public function scanAnomalies(Request $request, TenantContext $ctx, FinanceIntelligenceService $intelligence): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $alerts = $intelligence->scanAnomalies($company->id, (string) $request->input('as_of_date', date('Y-m-d')));

        return back()->with('flash', count($alerts).' continuous-close alerts refreshed.');
    }

    public function createRevenueSchedule(Request $request, TenantContext $ctx, IndAs115ScheduleService $indAs): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $data = $request->validate([
            'schedule_type' => ['required', 'in:DEFERRED_REVENUE,PREPAID_EXPENSE'],
            'contract_ref' => ['required', 'string', 'max:100'],
            'deferred_account_id' => ['required', 'integer'],
            'recognition_account_id' => ['required', 'integer'],
            'total_amount' => ['required', 'string'],
            'periods_count' => ['required', 'integer', 'min:2', 'max:60'],
            'start_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $schedule = $indAs->createSchedule(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                scheduleType: $data['schedule_type'],
                contractRef: $data['contract_ref'],
                deferredAccountId: (int) $data['deferred_account_id'],
                recognitionAccountId: (int) $data['recognition_account_id'],
                totalAmountMinor: Money::toMinor($data['total_amount']),
                periodsCount: (int) $data['periods_count'],
                startDate: $data['start_date'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Ind AS 115 schedule {$schedule->contract_ref} created.");
        } catch (AccountingException $e) {
            return back()->withErrors(['indas115' => $e->getMessage()]);
        }
    }

    public function recognizeRevenue(Request $request, int $scheduleId, TenantContext $ctx, IndAs115ScheduleService $indAs): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        try {
            $res = $indAs->recognizeDuePeriods(
                companyId: $company->id,
                scheduleId: $scheduleId,
                asOfDate: (string) $request->input('as_of_date', date('Y-m-d')),
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Recognized {$res['recognized_count']} Ind AS 115 periods.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['indas115' => $e->getMessage()]);
        }
    }

    public function runMrp(Request $request, TenantContext $ctx, LandedCostAndMrpService $erp): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'run_date' => ['required', 'date_format:Y-m-d'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required', 'numeric', 'gt:0'],
        ]);

        try {
            $run = $erp->runMrpNetting(
                companyId: $company->id,
                runDate: $data['run_date'],
                demands: [['item_id' => (int) $data['item_id'], 'qty' => (string) $data['qty']]],
            );

            return back()->with('flash', "MRP Run #{$run->id} completed.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }

    public function createBin(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'rack_code' => ['required', 'string', 'max:32'],
            'bin_code' => ['required', 'string', 'max:32'],
            'capacity_qty' => ['nullable', 'numeric', 'min:0'],
        ]);

        try {
            $bin = $dist->createBin(
                companyId: $company->id,
                godownId: (int) $data['godown_id'],
                rackCode: $data['rack_code'],
                binCode: $data['bin_code'],
                capacityQty: (string) ($data['capacity_qty'] ?? '0'),
            );

            return back()->with('flash', "Bin {$bin->rack_code}-{$bin->bin_code} added.");
        } catch (AccountingException $e) {
            return back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    public function createScheme(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $fy = $resolved['fy'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'scheme_type' => ['required', 'in:BUY_X_GET_Y,SLAB_DISCOUNT,RATE_DIFF_CLAIM'],
            'min_qty' => ['required', 'numeric', 'gt:0'],
            'free_qty' => ['nullable', 'numeric', 'min:0'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'item_id' => ['nullable', 'integer'],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $defaultFrom = $fy ? $fy->start_date->format('Y-m-d') : date('Y-m-d');

        try {
            $scheme = $dist->createScheme(
                companyId: $company->id,
                code: $data['code'],
                name: $data['name'],
                schemeType: $data['scheme_type'],
                minQty: (string) $data['min_qty'],
                freeQty: (string) ($data['free_qty'] ?? '0'),
                discountBps: (int) round((float) ($data['discount_pct'] ?? 0) * 100),
                itemId: ! empty($data['item_id']) ? (int) $data['item_id'] : null,
                validFrom: $data['valid_from'] ?? $defaultFrom,
                validTo: $data['valid_to'] ?? null,
            );

            return back()->with('flash', "Trade scheme {$scheme->code} activated.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    public function createRoute(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        abort_unless($company && $branch, 403);

        $data = $request->validate([
            'route_code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'salesman_name' => ['required', 'string', 'max:120'],
            'beat_day' => ['required', 'string', 'max:24'],
        ]);

        try {
            $route = $dist->createSalesRoute(
                companyId: $company->id,
                branchId: $branch->id,
                routeCode: $data['route_code'],
                routeName: $data['name'],
                salesmanName: $data['salesman_name'],
                beatDay: $data['beat_day'],
            );

            return back()->with('flash', "Beat route {$route->route_code} created.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    public function createConsolidationGroup(Request $request, TenantContext $ctx, ConsolidationService $consol): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'reporting_currency' => ['nullable', 'string', 'size:3'],
        ]);

        try {
            $group = $consol->createGroup(
                code: $data['code'],
                name: $data['name'],
                reportingCurrency: strtoupper((string) ($data['reporting_currency'] ?? 'INR')),
            );
            $consol->addMember($group->id, $company->id, 'PARENT', 10000);

            return back()->with('flash', "Consolidation Group {$group->name} created with active entity as Parent.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }

    public function syncIms(Request $request, TenantContext $ctx, DpiAndMessagingService $dpi): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        abort_unless($company && $branch, 403);

        $data = $request->validate([
            'supplies_json' => ['required', 'string'],
            'as_of_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $supplies = json_decode($data['supplies_json'], true);
        if (! is_array($supplies) || count($supplies) === 0) {
            return back()->withErrors(['ims' => 'Provide a valid non-empty JSON array of IMS supplier invoices.']);
        }

        try {
            $res = $dpi->syncImsSupplies($company->id, $branch->id, $supplies, $data['as_of_date'] ?? null);

            return back()->with('flash', 'Synced '.count($res).' IMS supplier invoice(s).');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['ims' => $e->getMessage()]);
        }
    }

    public function fetchAaFeed(Request $request, int $consentId, TenantContext $ctx, DpiAndMessagingService $dpi): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'transactions_json' => ['required', 'string'],
        ]);

        $txns = json_decode($data['transactions_json'], true);
        if (! is_array($txns) || count($txns) === 0) {
            return back()->withErrors(['intelligence' => 'Provide a valid non-empty JSON array of FI transactions.']);
        }

        try {
            $res = $dpi->fetchAaFeedAndReconcile($company->id, $consentId, $txns, $this->actorEmail($request));

            return back()->with('flash', 'AA Feed fetched & reconciled ('.($res['imported_count'] ?? 0).' lines, '.($res['auto_matched'] ?? 0).' matched).');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['intelligence' => $e->getMessage()]);
        }
    }

    public function dispatchEInvoiceDpi(Request $request, int $documentId, TenantContext $ctx, DpiAndMessagingService $dpi): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        try {
            $log = $dpi->dispatchEInvoiceViaGateway($company->id, $documentId, $this->actorEmail($request));

            return back()->with('flash', "DPI Gateway dispatched e-Invoice ({$log->status}).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function evaluateScheme(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): JsonResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'item_id' => ['required', 'integer'],
            'order_qty' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'string'],
            'as_of_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $res = $dist->evaluateSchemes(
            companyId: $company->id,
            itemId: (int) $data['item_id'],
            orderQty: (string) $data['order_qty'],
            unitPriceMinor: Money::toMinor($data['unit_price']),
            asOfDate: $data['as_of_date'],
        );

        return response()->json(['data' => $res]);
    }

    public function claimScheme(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'scheme_id' => ['required', 'integer'],
            'claim_amount' => ['required', 'string'],
            'claim_date' => ['required', 'date_format:Y-m-d'],
            'party_id' => ['nullable', 'integer'],
        ]);

        try {
            $claim = $dist->recordSchemeClaim(
                companyId: $company->id,
                schemeId: (int) $data['scheme_id'],
                claimAmountMinor: Money::toMinor($data['claim_amount']),
                claimDate: $data['claim_date'],
                partyId: ! empty($data['party_id']) ? (int) $data['party_id'] : null,
            );

            return back()->with('flash', "Recorded scheme claim #{$claim->id}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    public function createWorkCentre(Request $request, TenantContext $ctx, LandedCostAndMrpService $lc): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'hourly_cost' => ['nullable', 'string'],
            'daily_capacity_hours' => ['nullable', 'numeric', 'gt:0'],
        ]);

        try {
            $wc = $lc->createWorkCentre(
                companyId: $company->id,
                code: $data['code'],
                name: $data['name'],
                hourlyCostMinor: Money::toMinor((string) ($data['hourly_cost'] ?? '0')),
                dailyCapacityHours: (string) ($data['daily_capacity_hours'] ?? '8.00'),
            );

            return back()->with('flash', "Work centre {$wc->code} created.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }

    public function assignLotBin(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'lot_id' => ['required', 'integer'],
            'bin_id' => ['required', 'integer'],
        ]);

        try {
            $lot = $dist->assignLotToBin($company->id, (int) $data['lot_id'], (int) $data['bin_id']);

            return back()->with('flash', "Stock lot #{$lot->id} assigned to bin.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    public function fefoPick(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): JsonResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'godown_id' => ['required', 'integer'],
            'item_id' => ['required', 'integer'],
            'qty' => ['required', 'numeric', 'gt:0'],
        ]);

        $plan = $dist->suggestFefoPick(
            companyId: $company->id,
            godownId: (int) $data['godown_id'],
            itemId: (int) $data['item_id'],
            requiredQty: (string) $data['qty'],
        );

        return response()->json(['data' => $plan]);
    }

    public function recordVisit(Request $request, TenantContext $ctx, DistributionAndSchemeService $dist): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'sales_route_id' => ['required', 'integer'],
            'party_id' => ['required', 'integer'],
            'visit_date' => ['required', 'date_format:Y-m-d'],
            'order_amount' => ['nullable', 'string'],
            'collection_amount' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            $visit = $dist->recordRouteVisit(
                companyId: $company->id,
                routeId: (int) $data['sales_route_id'],
                partyId: (int) $data['party_id'],
                visitDate: $data['visit_date'],
                orderAmountMinor: Money::toMinor((string) ($data['order_amount'] ?? '0')),
                collectionMinor: Money::toMinor((string) ($data['collection_amount'] ?? '0')),
                notes: $data['notes'] ?? null,
            );

            return back()->with('flash', "Salesman visit #{$visit->id} logged.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['distribution' => $e->getMessage()]);
        }
    }

    public function threeWayMatch(Request $request, TenantContext $ctx, FinanceIntelligenceService $intelligence): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'document_id' => ['required', 'integer'],
        ]);

        try {
            $result = $intelligence->verifyThreeWayMatch($company->id, (int) $data['document_id']);
            $status = $result['match_status'] ?? ($result['status'] ?? 'VERIFIED');

            return back()->with('flash', "3-Way Match ({$status}) completed for document #{$data['document_id']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['intelligence' => $e->getMessage()]);
        }
    }

    public function createAaConsent(Request $request, TenantContext $ctx, DpiAndMessagingService $dpi): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'fip_id' => ['required', 'string', 'max:60'],
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $consent = $dpi->createAaConsent(
                companyId: $company->id,
                bankAccountId: (int) $data['bank_account_id'],
                fipId: $data['fip_id'],
                dateFrom: $data['date_from'],
                dateTo: $data['date_to'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "AA Consent {$consent->consent_handle} created ({$consent->status}).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['intelligence' => $e->getMessage()]);
        }
    }

    public function activateAaConsent(Request $request, TenantContext $ctx, DpiAndMessagingService $dpi, int $consentId): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        try {
            $consent = $dpi->activateAaConsent($company->id, $consentId);

            return back()->with('flash', "AA Consent {$consent->consent_handle} activated.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['intelligence' => $e->getMessage()]);
        }
    }

    public function sendOutboundMessage(Request $request, TenantContext $ctx, DpiAndMessagingService $dpi): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'channel' => ['required', 'in:WHATSAPP,SMS,EMAIL'],
            'recipient' => ['required', 'string', 'max:160'],
            'template_code' => ['required', 'string', 'max:80'],
            'message_text' => ['required', 'string', 'max:1000'],
        ]);

        $msg = $dpi->sendOutboundMessage(
            companyId: $company->id,
            channel: $data['channel'],
            recipient: $data['recipient'],
            templateCode: $data['template_code'],
            payload: ['text' => $data['message_text'], 'message' => $data['message_text']],
        );

        return back()->with('flash', "{$msg->channel} message queued to {$msg->recipient}.");
    }

    public function addGroupMember(Request $request, TenantContext $ctx, ConsolidationService $consol): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'member_company_id' => ['required_without:company_id', 'nullable', 'integer'],
            'company_id' => ['required_without:member_company_id', 'nullable', 'integer'],
            'role' => ['required', 'in:PARENT,SUBSIDIARY'],
            'ownership_bps' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);

        $user = $request->user();
        $groupId = (int) $data['group_id'];
        $targetCompanyId = (int) ($data['member_company_id'] ?? $data['company_id']);
        $allowedTarget = $user && ($user->is_super_admin || CompanyUser::query()
            ->where('company_id', $targetCompanyId)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->exists());
        abort_unless($allowedTarget, 403);

        try {
            $consol->assertUserGroupAccess($groupId, (int) $user->id, (bool) $user->is_super_admin);
            $consol->addMember(
                groupId: $groupId,
                companyId: $targetCompanyId,
                role: $data['role'],
                ownershipBps: (int) ($data['ownership_bps'] ?? 10000),
            );

            return back()->with('flash', 'Entity added to consolidation group.');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }

    public function applyLandedCost(Request $request, TenantContext $ctx, LandedCostAndMrpService $lc): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403);

        $data = $request->validate([
            'cost_date' => ['required', 'date_format:Y-m-d'],
            'clearing_account_id' => ['required', 'integer'],
            'total_charge' => ['required', 'string'],
            'lot_ids' => ['required', 'array', 'min:1'],
            'lot_ids.*' => ['integer'],
            'basis' => ['required', 'in:VALUE,QUANTITY'],
        ]);

        try {
            $voucher = $lc->applyLandedCost(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                costDate: $data['cost_date'],
                clearingAccountId: (int) $data['clearing_account_id'],
                totalChargeMinor: Money::toMinor($data['total_charge']),
                lotIds: array_map('intval', $data['lot_ids']),
                basis: $data['basis'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Landed cost {$voucher->voucher_no} capitalized.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }

    public function postIntercompany(Request $request, TenantContext $ctx, ConsolidationService $consol): RedirectResponse
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $fy = $resolved['fy'];
        abort_unless($company && $fy, 403);

        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'seller_company_id' => ['required', 'integer'],
            'buyer_company_id' => ['required', 'integer', 'different:seller_company_id'],
            'amount' => ['required', 'string'],
            'txn_date' => ['required', 'date_format:Y-m-d'],
            'narration' => ['nullable', 'string', 'max:250'],
        ]);

        $user = $request->user();
        $sellerId = (int) $data['seller_company_id'];
        $buyerId = (int) $data['buyer_company_id'];
        $hasSeller = $user && ($user->is_super_admin || CompanyUser::query()->where('company_id', $sellerId)->where('user_id', $user->id)->where('is_active', true)->exists());
        $hasBuyer = $user && ($user->is_super_admin || CompanyUser::query()->where('company_id', $buyerId)->where('user_id', $user->id)->where('is_active', true)->exists());
        abort_unless($hasSeller && $hasBuyer, 403, 'Cross-tenant access denied for intercompany parties.');

        try {
            $consol->assertUserGroupAccess((int) $data['group_id'], (int) $user->id, (bool) $user->is_super_admin);
            $link = $consol->postIntercompanyTransaction(
                groupId: (int) $data['group_id'],
                sellerCompanyId: $sellerId,
                buyerCompanyId: $buyerId,
                amountMinor: Money::toMinor($data['amount']),
                txnDate: $data['txn_date'],
                fyCode: $fy->code,
                narration: $data['narration'] ?? 'Intercompany Mirror Posting',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Intercompany mirror vouchers posted (#{$link->seller_voucher_id} <-> #{$link->buyer_voucher_id}).");
        } catch (AccountingException $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }
}
