<?php

declare(strict_types=1);

namespace App\Domains\Governance\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Voucher;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Governance\Models\ApprovalRequest;
use App\Domains\Governance\Models\ApprovalRule;
use App\Domains\Governance\Models\AuditLog;
use App\Domains\Governance\Models\RbacRole;
use App\Domains\Governance\Models\RbacUserRole;
use App\Domains\Organization\Models\Branch;
use App\Domains\Parties\Models\CommercialDocument;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Payroll\Models\PayrollRun;
use Illuminate\Support\Facades\DB;

/**
 * Granular RBAC (Admin, CA/Auditor, Approver, Accountant, POS Cashier, Viewer),
 * Separation-of-Duties Maker-Checker Approval Queues, and MCA Audit Edit Log Diff Viewer.
 */
final class RbacAndApprovalService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly CommercialPipelineService $pipeline,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * @return array<string, RbacRole>
     */
    public function seedStandardRoles(int $companyId): array
    {
        $defs = [
            ['ADMIN', 'Company Administrator', 'Full administrative & configuration access', ['*'], 0],
            ['CA_AUDITOR', 'Chartered Accountant / Auditor', 'Read reports, GST/TDS filings, verify audit logs, add audit remarks', ['reports.view', 'tax.view', 'audit.verify', 'backups.view', 'inventory.view', 'vouchers.view', 'documents.view'], 0],
            ['APPROVER', 'Finance Approver (Checker)', 'Approve/Reject vouchers, POs, credit overrides & payroll runs', ['reports.view', 'vouchers.view', 'vouchers.approve', 'documents.view', 'documents.approve', 'parties.override_credit', 'approvals.review'], 500000000],
            ['ACCOUNTANT', 'Senior Accountant (Maker)', 'Create draft/standard vouchers, invoices, BRS, fixed assets & payroll', ['reports.view', 'vouchers.view', 'vouchers.create', 'vouchers.reverse', 'accounts.manage', 'parties.manage', 'documents.view', 'documents.create', 'inventory.view', 'inventory.manage', 'tax.view', 'tax.manage', 'banking.manage', 'assets.manage', 'payroll.prepare', 'payroll.pay', 'pos.operate', 'upi.collect', 'udfs.manage', 'imports.manage'], 0],
            ['POS_CASHIER', 'Retail POS Cashier', 'Operate POS sessions, split-tender bills & UPI QR collections', ['pos.operate', 'upi.collect', 'inventory.view', 'parties.manage', 'documents.create', 'reports.view'], 0],
            ['VIEWER', 'Read-Only Viewer', 'View dashboards & read-only financial statements', ['reports.view', 'inventory.view', 'vouchers.view', 'documents.view', 'tax.view'], 0],
        ];

        $map = [];
        foreach ($defs as [$code, $name, $desc, $perms, $maxAmt]) {
            $map[$code] = RbacRole::query()->firstOrCreate(
                ['company_id' => $companyId, 'role_code' => $code],
                [
                    'role_name' => $name,
                    'description' => $desc,
                    'permissions_json' => $perms,
                    'max_approval_amount_minor' => $maxAmt,
                    'is_system' => true,
                ]
            );
        }

        return $map;
    }

    public function assignUserRole(
        int $companyId,
        string $actorIdentifier,
        string $roleCode,
        ?array $allowedBranchIds = null,
        ?array $allowedVoucherTypes = null,
        string $actor = 'admin',
    ): RbacUserRole {
        $roles = $this->seedStandardRoles($companyId);
        $code = strtoupper(trim($roleCode));
        $role = $roles[$code] ?? RbacRole::query()->where('company_id', $companyId)->where('role_code', $code)->firstOrFail();

        $assignment = RbacUserRole::query()->updateOrCreate(
            ['company_id' => $companyId, 'actor_identifier' => trim($actorIdentifier)],
            [
                'role_id' => $role->id,
                'allowed_branch_ids_json' => $allowedBranchIds,
                'allowed_voucher_types_json' => $allowedVoucherTypes ? array_map('strtoupper', $allowedVoucherTypes) : null,
                'is_active' => true,
            ]
        );

        $this->auditLog->append($companyId, 'RBAC_ASSIGNMENT', $assignment->id, 'ASSIGN', $actor, after: [
            'actor_identifier' => $actorIdentifier,
            'role_code' => $code,
        ]);

        return $assignment->fresh('role');
    }

    public function checkPermission(
        int $companyId,
        string $actorIdentifier,
        string $permission,
        ?int $branchId = null,
        ?string $voucherType = null,
        ?int $amountMinor = null,
    ): bool {
        $assignment = RbacUserRole::query()
            ->where('company_id', $companyId)
            ->where('actor_identifier', trim($actorIdentifier))
            ->where('is_active', true)
            ->with('role')
            ->first();

        if (! $assignment || ! $assignment->role) {
            return false;
        }

        $perms = $assignment->role->permissions_json ?? [];
        if (! in_array('*', $perms, true) && ! in_array($permission, $perms, true)) {
            return false;
        }

        if ($branchId !== null && ! empty($assignment->allowed_branch_ids_json)) {
            if (! in_array($branchId, array_map('intval', $assignment->allowed_branch_ids_json), true)) {
                return false;
            }
        }

        if ($voucherType !== null && ! empty($assignment->allowed_voucher_types_json)) {
            if (! in_array(strtoupper($voucherType), $assignment->allowed_voucher_types_json, true)) {
                return false;
            }
        }

        if ($amountMinor !== null && $assignment->role->max_approval_amount_minor > 0 && $amountMinor > $assignment->role->max_approval_amount_minor) {
            return false;
        }

        return true;
    }

    public function assertAuthorized(
        int $companyId,
        string $actorIdentifier,
        string $permission,
        ?int $branchId = null,
        ?string $voucherType = null,
        ?int $amountMinor = null,
    ): void {
        if (! $this->checkPermission($companyId, $actorIdentifier, $permission, $branchId, $voucherType, $amountMinor)) {
            throw new AccountingValidationException("Actor '{$actorIdentifier}' lacks permission '{$permission}' for requested scope.");
        }
    }

    public function addApprovalRule(
        int $companyId,
        string $entityType,
        int $minAmountMinor,
        string $requiredRoleCode = 'APPROVER',
        bool $requireCheckerDiffFromMaker = true,
    ): ApprovalRule {
        return ApprovalRule::query()->create([
            'company_id' => $companyId,
            'entity_type' => strtoupper(trim($entityType)),
            'min_amount_minor' => max(0, $minAmountMinor),
            'required_role_code' => strtoupper(trim($requiredRoleCode)),
            'require_checker_diff_from_maker' => $requireCheckerDiffFromMaker,
            'is_active' => true,
        ]);
    }

    public function submitApprovalRequest(
        int $companyId,
        string $entityType,
        int $entityId,
        int $amountMinor,
        string $requestedBy,
        ?int $branchId = null,
        ?string $remarks = null,
    ): ApprovalRequest {
        $type = strtoupper(trim($entityType));
        if ($branchId !== null) {
            Branch::query()->where('company_id', $companyId)->findOrFail($branchId);
        }
        match ($type) {
            'VOUCHER' => Voucher::query()->where('company_id', $companyId)->findOrFail($entityId),
            'COMMERCIAL_DOC', 'COMMERCIAL_DOCUMENT' => CommercialDocument::query()->where('company_id', $companyId)->findOrFail($entityId),
            'PAYROLL_RUN' => PayrollRun::query()->where('company_id', $companyId)->findOrFail($entityId),
            default => null,
        };

        return ApprovalRequest::query()->create([
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'entity_type' => $type,
            'entity_id' => $entityId,
            'amount_minor' => max(0, $amountMinor),
            'requested_by' => trim($requestedBy),
            'requested_at' => now(),
            'status' => 'PENDING',
            'remarks' => $remarks,
        ]);
    }

    /**
     * Maker-Checker Checker Action: enforces permission, approval limit, and Maker != Checker separation of duties.
     */
    public function reviewApprovalRequest(
        int $companyId,
        int $requestId,
        string $decision,
        string $reviewerActor,
        ?string $remarks = null,
    ): ApprovalRequest {
        $act = strtoupper(trim($decision));
        if (! in_array($act, ['APPROVED', 'REJECTED'], true)) {
            throw new AccountingValidationException("decision must be 'APPROVED' or 'REJECTED'.");
        }

        return DB::transaction(function () use ($companyId, $requestId, $act, $reviewerActor, $remarks): ApprovalRequest {
            $req = ApprovalRequest::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($requestId);
            if ($req->status !== 'PENDING') {
                throw new AccountingValidationException("Approval request #{$req->id} is already {$req->status}.");
            }

            $rule = ApprovalRule::query()
                ->where('company_id', $companyId)
                ->where('entity_type', $req->entity_type)
                ->where('is_active', true)
                ->where('min_amount_minor', '<=', $req->amount_minor)
                ->orderByDesc('min_amount_minor')
                ->first();

            if ($rule && $rule->require_checker_diff_from_maker && trim($reviewerActor) === trim($req->requested_by)) {
                throw new AccountingValidationException('Maker-Checker violation: creator cannot approve their own submission.');
            }

            $permNeeded = $req->entity_type === 'COMMERCIAL_DOCUMENT' ? 'documents.approve' : 'vouchers.approve';
            $this->assertAuthorized($companyId, $reviewerActor, $permNeeded, $req->branch_id, amountMinor: $req->amount_minor);

            if ($act === 'APPROVED') {
                if ($req->entity_type === 'VOUCHER') {
                    $this->ledger->approveAndPostVoucher($companyId, $req->entity_id, $reviewerActor);
                } elseif ($req->entity_type === 'COMMERCIAL_DOCUMENT') {
                    $doc = CommercialDocument::query()->where('company_id', $companyId)->findOrFail($req->entity_id);
                    if (in_array($doc->status, ['DRAFT', 'PENDING_APPROVAL'], true)) {
                        $this->pipeline->postDocument($companyId, $doc->id, creditOverrideBy: $reviewerActor, actor: $reviewerActor);
                    }
                }
            } elseif ($req->entity_type === 'COMMERCIAL_DOCUMENT') {
                CommercialDocument::query()
                    ->where('company_id', $companyId)
                    ->where('id', $req->entity_id)
                    ->where('status', 'PENDING_APPROVAL')
                    ->update(['status' => 'REJECTED']);
            }

            $req->status = $act;
            $req->reviewed_by = trim($reviewerActor);
            $req->reviewed_at = now();
            $req->remarks = $remarks ?? $req->remarks;
            $req->save();

            $this->auditLog->append($companyId, 'APPROVAL_REQUEST', $req->id, $act, $reviewerActor, after: [
                'entity_type' => $req->entity_type,
                'entity_id' => $req->entity_id,
                'decision' => $act,
            ]);

            return $req->fresh();
        });
    }

    /**
     * MCA Audit Trail Diff Viewer comparing before_json vs after_json per field.
     *
     * @return list<array<string, mixed>>
     */
    public function getAuditLogDiffs(int $companyId, int $limit = 30): array
    {
        $logs = AuditLog::query()
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $out = [];
        foreach ($logs as $log) {
            $before = is_array($log->before_json) ? $log->before_json : [];
            $after = is_array($log->after_json) ? $log->after_json : [];
            $keys = array_unique(array_merge(array_keys($before), array_keys($after)));

            $changes = [];
            foreach ($keys as $k) {
                $b = $before[$k] ?? null;
                $a = $after[$k] ?? null;
                if ($b !== $a) {
                    $changes[] = [
                        'field' => (string) $k,
                        'before' => is_array($b) ? json_encode($b) : $b,
                        'after' => is_array($a) ? json_encode($a) : $a,
                    ];
                }
            }

            $out[] = [
                'id' => $log->id,
                'entity_type' => $log->entity_type,
                'entity_id' => $log->entity_id,
                'action' => $log->action,
                'actor' => $log->actor,
                'created_at' => $log->created_at,
                'entry_hash' => $log->entry_hash,
                'changes' => array_slice($changes, 0, 20),
            ];
        }

        return $out;
    }
}
