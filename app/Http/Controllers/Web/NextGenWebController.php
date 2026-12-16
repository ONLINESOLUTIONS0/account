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
use App\Http\Controllers\Controller;
use App\Support\Money;
use App\Support\TenantContext;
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

        $res = $indAs->recognizeDuePeriods(
            companyId: $company->id,
            scheduleId: $scheduleId,
            asOfDate: (string) $request->input('as_of_date', date('Y-m-d')),
            actor: $this->actorEmail($request),
        );

        return back()->with('flash', "Recognized {$res['recognized_count']} Ind AS 115 periods.");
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

        $run = $erp->runMrpNetting(
            companyId: $company->id,
            runDate: $data['run_date'],
            demands: [['item_id' => (int) $data['item_id'], 'qty' => (string) $data['qty']]],
        );

        return back()->with('flash', "MRP Run #{$run->id} completed.");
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
        abort_unless($company !== null, 403);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'scheme_type' => ['required', 'in:BUY_X_GET_Y,SLAB_DISCOUNT,RATE_DIFF_CLAIM'],
            'min_qty' => ['required', 'numeric', 'gt:0'],
            'free_qty' => ['nullable', 'numeric', 'min:0'],
            'discount_pct' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'item_id' => ['nullable', 'integer'],
        ]);

        $scheme = $dist->createScheme(
            companyId: $company->id,
            code: $data['code'],
            name: $data['name'],
            schemeType: $data['scheme_type'],
            minQty: (string) $data['min_qty'],
            freeQty: (string) ($data['free_qty'] ?? '0'),
            discountBps: (int) round((float) ($data['discount_pct'] ?? 0) * 100),
            itemId: ! empty($data['item_id']) ? (int) $data['item_id'] : null,
            validFrom: date('Y-01-01'),
        );

        return back()->with('flash', "Trade scheme {$scheme->code} activated.");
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

        $route = $dist->createSalesRoute(
            companyId: $company->id,
            branchId: $branch->id,
            routeCode: $data['route_code'],
            routeName: $data['name'],
            salesmanName: $data['salesman_name'],
            beatDay: $data['beat_day'],
        );

        return back()->with('flash', "Beat route {$route->route_code} created.");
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

        $group = $consol->createGroup(
            code: $data['code'],
            name: $data['name'],
            reportingCurrency: strtoupper((string) ($data['reporting_currency'] ?? 'INR')),
        );
        $consol->addMember($group->id, $company->id, 'PARENT', 10000);

        return back()->with('flash', "Consolidation Group {$group->name} created with active entity as Parent.");
    }

    public function postIntercompany(Request $request, ConsolidationService $consol): RedirectResponse
    {
        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'seller_company_id' => ['required', 'integer'],
            'buyer_company_id' => ['required', 'integer'],
            'amount' => ['required', 'string'],
            'txn_date' => ['required', 'date_format:Y-m-d'],
            'narration' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            $link = $consol->postIntercompanyTransaction(
                groupId: (int) $data['group_id'],
                sellerCompanyId: (int) $data['seller_company_id'],
                buyerCompanyId: (int) $data['buyer_company_id'],
                amountMinor: Money::toMinor($data['amount']),
                txnDate: $data['txn_date'],
                narration: $data['narration'] ?? 'Intercompany Mirror Posting',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Intercompany mirror vouchers posted (#{$link->seller_voucher_id} <-> #{$link->buyer_voucher_id}).");
        } catch (AccountingException $e) {
            return back()->withErrors(['consolidation' => $e->getMessage()]);
        }
    }
}
