<?php

declare(strict_types=1);

namespace App\Support;

use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\CompanyUser;
use App\Domains\Organization\Models\FinancialYear;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Resolves the authenticated user's active tenant company, branch, financial year,
 * UI mode (SIMPLE vs PRO), and preferred language (en / hi / hinglish).
 */
final class TenantContext
{
    /**
     * @return array{
     *   company: Company|null,
     *   branch: Branch|null,
     *   fy: FinancialYear|null,
     *   membership: CompanyUser|null,
     *   companies: Collection<int, Company>,
     *   ui_mode: string,
     *   locale: string
     * }
     */
    public function resolveForRequest(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return [
                'company' => null,
                'branch' => null,
                'fy' => null,
                'membership' => null,
                'companies' => collect(),
                'ui_mode' => 'SIMPLE',
                'locale' => 'en',
            ];
        }

        $companiesQuery = Company::query()->with(['branches', 'financialYears'])->orderBy('id');
        if (! $user->is_super_admin) {
            $memberCompanyIds = CompanyUser::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->pluck('company_id');
            $companiesQuery->whereIn('id', $memberCompanyIds);
        }

        $companies = $companiesQuery->get();
        $requestedCompanyId = (int) ($request->input('company_id')
            ?? $request->query('company_id')
            ?? $request->header('X-Company-Id')
            ?? $request->session()->get('active_company_id', 0));

        $company = $requestedCompanyId > 0
            ? ($companies->firstWhere('id', $requestedCompanyId) ?? $companies->first())
            : $companies->first();

        if (! $company) {
            return [
                'company' => null,
                'branch' => null,
                'fy' => null,
                'membership' => null,
                'companies' => $companies,
                'ui_mode' => $user->ui_mode ?? 'SIMPLE',
                'locale' => $user->locale ?? 'en',
            ];
        }

        $membership = CompanyUser::query()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->first();

        $requestedBranchId = (int) ($request->input('branch_id') ?? $request->query('branch_id') ?? ($request->hasSession() ? $request->session()->get('active_branch_id') : null) ?? 0);
        $branch = $requestedBranchId > 0
            ? $company->branches->firstWhere('id', $requestedBranchId)
            : null;
        if (! $branch && $membership?->default_branch_id) {
            $branch = $company->branches->firstWhere('id', $membership->default_branch_id);
        }
        $branch = $branch ?? $company->branches->first();

        $requestedFyId = (int) ($request->input('financial_year_id') ?? $request->query('financial_year_id') ?? ($request->hasSession() ? $request->session()->get('active_fy_id') : null) ?? 0);
        $fy = $requestedFyId > 0
            ? $company->financialYears->firstWhere('id', $requestedFyId)
            : null;
        $fy = $fy ?? $company->financialYears->firstWhere('is_active', true) ?? $company->financialYears->first();

        $uiMode = strtoupper((string) ($membership?->ui_mode_override ?? $user->ui_mode ?? 'SIMPLE'));
        if (! in_array($uiMode, ['SIMPLE', 'PRO'], true)) {
            $uiMode = 'SIMPLE';
        }

        return [
            'company' => $company,
            'branch' => $branch,
            'fy' => $fy,
            'membership' => $membership,
            'companies' => $companies,
            'ui_mode' => $uiMode,
            'locale' => (string) ($user->locale ?? 'en'),
        ];
    }
}
