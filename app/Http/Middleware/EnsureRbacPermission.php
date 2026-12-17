<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Governance\Services\RbacAndApprovalService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces company-scoped RBAC permissions across API and Web routes.
 */
final class EnsureRbacPermission
{
    public function __construct(
        private readonly RbacAndApprovalService $rbac,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user) {
            return $this->deny($request, 401, 'Authentication required.');
        }

        if ($user->is_super_admin) {
            return $next($request);
        }

        $companyId = (int) ($request->route('companyId') ?? $request->attributes->get('active_company_id', 0));
        if ($companyId <= 0) {
            return $this->deny($request, 403, 'Company scope missing for permission check.');
        }

        $branchId = $request->input('branch_id') ?? $request->query('branch_id');
        $voucherType = $request->input('voucher_type');

        $allowed = $this->rbac->checkPermission(
            companyId: $companyId,
            actorIdentifier: $user->email,
            permission: $permission,
            branchId: ($branchId !== null && $branchId !== '') ? (int) $branchId : null,
            voucherType: is_string($voucherType) && $voucherType !== '' ? $voucherType : null,
        );

        if (! $allowed) {
            Log::channel('cert_in_siem')->warning('security.rbac_denied', [
                'ist_timestamp' => now('Asia/Kolkata')->toIso8601String(),
                'company_id' => $companyId,
                'user_email' => $user->email,
                'permission' => $permission,
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            return $this->deny($request, 403, "Forbidden: missing permission '{$permission}'.");
        }

        return $next($request);
    }

    private function deny(Request $request, int $status, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json(['error' => $message], $status);
        }

        abort($status, $message);
    }
}
