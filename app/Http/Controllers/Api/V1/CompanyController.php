<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\CompanyUser;
use App\Domains\Organization\Services\OrganizationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401, 'Authentication required.');

        $query = Company::query()->with(['branches', 'financialYears'])->orderBy('id');
        if (! $user->is_super_admin) {
            $memberIds = CompanyUser::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->pluck('company_id');
            $query->whereIn('id', $memberIds);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request, OrganizationService $org): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:200'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'base_currency' => ['nullable', 'string', 'size:3'],
            'state_code' => ['nullable', 'string', 'max:10'],
            'pan' => ['nullable', 'string', 'max:20'],
            'gst_scheme' => ['nullable', 'in:REGULAR,COMPOSITION,UNREGISTERED'],
            'ho_gstin' => ['nullable', 'string', 'max:20'],
            'fy_code' => ['nullable', 'string', 'max:32'],
            'fy_start_date' => ['nullable', 'date_format:Y-m-d'],
            'fy_end_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $actor = $this->actorEmail($request);
        $boot = $org->createCompany(
            code: $data['code'],
            name: $data['name'],
            legalName: $data['legal_name'] ?? null,
            baseCurrency: $data['base_currency'] ?? 'INR',
            stateCode: $data['state_code'] ?? '27',
            pan: $data['pan'] ?? null,
            gstScheme: $data['gst_scheme'] ?? 'REGULAR',
            hoGstin: $data['ho_gstin'] ?? null,
            fyCode: $data['fy_code'] ?? '2026-27',
            fyStartDate: $data['fy_start_date'] ?? '2026-04-01',
            fyEndDate: $data['fy_end_date'] ?? '2027-03-31',
            actor: $actor,
        );

        $org->attachUserToCompany(
            companyId: $boot['company']->id,
            userId: (int) $request->user()->id,
            userEmail: $actor,
            roleCode: 'ADMIN',
            defaultBranchId: $boot['branch']->id,
            actor: $actor,
        );

        return response()->json(['data' => $boot], 201);
    }

    public function accounts(int $companyId): JsonResponse
    {
        $rows = app('db')->table('accounts as a')
            ->join('account_groups as g', 'g.id', '=', 'a.group_id')
            ->where('a.company_id', $companyId)
            ->orderBy('g.display_order')
            ->orderBy('a.code')
            ->get([
                'a.*', 'g.code as group_code', 'g.name as group_name',
                'g.root_type', 'g.nature', 'g.affects_gross_profit',
            ]);

        return response()->json(['data' => $rows]);
    }

    public function createAccount(Request $request, int $companyId, LedgerService $ledger): JsonResponse
    {
        $data = $request->validate([
            'group_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:180'],
            'normal_balance' => ['nullable', 'in:DR,CR'],
            'account_subtype' => ['nullable', 'string', 'max:48'],
            'opening_balance_minor' => ['nullable', 'integer', 'min:0'],
            'opening_balance_type' => ['nullable', 'in:DR,CR'],
            'financial_year_id' => ['nullable', 'integer'],
        ]);

        $account = $ledger->createAccount(
            companyId: $companyId,
            groupId: (int) $data['group_id'],
            code: $data['code'],
            name: $data['name'],
            normalBalance: $data['normal_balance'] ?? null,
            accountSubtype: $data['account_subtype'] ?? 'GENERAL',
            openingBalanceMinor: (int) ($data['opening_balance_minor'] ?? 0),
            openingBalanceType: $data['opening_balance_type'] ?? null,
            financialYearId: isset($data['financial_year_id']) ? (int) $data['financial_year_id'] : null,
            actor: $this->actorEmail($request),
        );

        return response()->json(['data' => $account], 201);
    }
}
