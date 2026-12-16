<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\CompanyUser;
use App\Domains\Organization\Services\TenantDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces authenticated tenant membership (company_users) and cross-company branch isolation.
 */
final class TenantScopeMiddleware
{
    public function __construct(
        private readonly TenantDatabaseManager $tenantDb,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $this->deny($request, 401, 'Authentication required.');
        }

        $companyId = $this->resolveCompanyId($request, $user->id, (bool) $user->is_super_admin);
        if ($companyId === null) {
            return $this->deny($request, 403, 'No active company access found for this user.');
        }

        $company = Company::query()->find($companyId);
        if (! $company || ! $company->is_active) {
            return $this->deny($request, 403, 'Target company is missing or inactive.');
        }

        if (! $user->is_super_admin) {
            $hasMembership = CompanyUser::query()
                ->where('company_id', $companyId)
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->exists();

            if (! $hasMembership) {
                return $this->deny($request, 403, 'Cross-tenant access denied for requested company.');
            }
        }

        $branchId = $request->input('branch_id') ?? $request->query('branch_id');
        if ($branchId !== null && $branchId !== '') {
            $branchOk = Branch::query()
                ->where('company_id', $companyId)
                ->where('id', (int) $branchId)
                ->exists();
            if (! $branchOk) {
                return $this->deny($request, 403, 'Cross-tenant branch access denied.');
            }
        }

        $this->tenantDb->configureIsolatedConnection($company);
        $request->attributes->set('active_company_id', $companyId);

        return $next($request);
    }

    private function resolveCompanyId(Request $request, int $userId, bool $isSuperAdmin): ?int
    {
        $routeCompanyId = $request->route('companyId');
        if ($routeCompanyId !== null) {
            return (int) $routeCompanyId;
        }

        $explicitId = $request->input('company_id') ?? $request->query('company_id') ?? $request->header('X-Company-Id');
        if ($explicitId !== null && $explicitId !== '') {
            return (int) $explicitId;
        }

        if ($request->hasSession() && $request->session()->has('active_company_id')) {
            return (int) $request->session()->get('active_company_id');
        }

        $firstMemberCompany = CompanyUser::query()
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->orderBy('id')
            ->value('company_id');
        if ($firstMemberCompany !== null) {
            return (int) $firstMemberCompany;
        }

        if ($isSuperAdmin) {
            $firstCompany = Company::query()->orderBy('id')->value('id');

            return $firstCompany !== null ? (int) $firstCompany : null;
        }

        return null;
    }

    private function deny(Request $request, int $status, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => $message], $status);
        }

        if ($status === 401) {
            return redirect()->route('login');
        }

        abort($status, $message);
    }
}
