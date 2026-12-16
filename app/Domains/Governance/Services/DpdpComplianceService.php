<?php

declare(strict_types=1);

namespace App\Domains\Governance\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Governance\Models\DpdpErasureRequest;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Models\PartyAddress;
use App\Domains\Payroll\Models\Employee;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Implements DPDP Act 2023 PII pseudonymization / cryptographic erasure while preserving
 * 8-year statutory accounting ledgers, tax state codes, and SHA-256 hash-chained audit logs.
 */
final class DpdpComplianceService
{
    public function __construct(
        private readonly AuditLogService $auditLog,
    ) {}

    public function pseudonymizeSubject(
        int $companyId,
        string $subjectType,
        int $subjectId,
        string $reason,
        string $actor,
    ): DpdpErasureRequest {
        $type = strtoupper(trim($subjectType));
        if (! in_array($type, ['PARTY', 'EMPLOYEE', 'USER'], true)) {
            throw new AccountingValidationException("Unsupported DPDP erasure subject_type: {$subjectType}");
        }

        return DB::transaction(function () use ($companyId, $type, $subjectId, $reason, $actor): DpdpErasureRequest {
            $token = 'DPDP-'.strtoupper(substr(hash('sha256', "{$companyId}|{$type}|{$subjectId}|".microtime(true)), 0, 12));

            $erasedFields = match ($type) {
                'PARTY' => $this->erasePartyPii($companyId, $subjectId, $token),
                'EMPLOYEE' => $this->eraseEmployeePii($companyId, $subjectId, $token),
                'USER' => $this->eraseUserPii($companyId, $subjectId, $token),
            };

            $record = DpdpErasureRequest::query()->create([
                'company_id' => $companyId,
                'subject_type' => $type,
                'subject_id' => $subjectId,
                'pseudonym_token' => $token,
                'reason' => trim($reason),
                'requested_by' => trim($actor),
                'erased_fields_json' => $erasedFields,
                'status' => 'COMPLETED',
                'executed_at' => now(),
            ]);

            // Record only non-PII erasure token in the immutable hash-chained audit log.
            $this->auditLog->append($companyId, 'DPDP_ERASURE', $record->id, 'PSEUDONYMIZE', $actor, after: [
                'subject_type' => $type,
                'subject_id' => $subjectId,
                'pseudonym_token' => $token,
                'erased_fields' => $erasedFields,
            ]);

            return $record;
        });
    }

    /**
     * @return list<string>
     */
    private function erasePartyPii(int $companyId, int $partyId, string $token): array
    {
        $party = Party::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($partyId);
        $party->update([
            'name' => "Redacted Contact ({$token})",
            'legal_name' => null,
            'email' => null,
            'phone' => null,
            'pan' => null,
            'udyam_number' => null,
            'salesman_code' => null,
            'route_name' => null,
        ]);

        PartyAddress::query()->where('party_id', $party->id)->update([
            'line1' => '[REDACTED]',
            'line2' => null,
            'city' => null,
            'postal_code' => null,
        ]);

        return ['name', 'legal_name', 'email', 'phone', 'pan', 'udyam_number', 'addresses'];
    }

    /**
     * @return list<string>
     */
    private function eraseEmployeePii(int $companyId, int $employeeId, string $token): array
    {
        $emp = Employee::query()->where('company_id', $companyId)->lockForUpdate()->findOrFail($employeeId);
        $emp->update([
            'full_name' => "Redacted Employee ({$token})",
            'pan' => null,
            'uan' => null,
            'pf_number' => null,
            'esic_ip_number' => null,
            'bank_name' => null,
            'bank_account_no' => null,
            'ifsc_code' => null,
        ]);

        return ['full_name', 'pan', 'uan', 'pf_number', 'esic_ip_number', 'bank_name', 'bank_account_no', 'ifsc_code'];
    }

    /**
     * @return list<string>
     */
    private function eraseUserPii(int $companyId, int $userId, string $token): array
    {
        $member = DB::table('company_users')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->first();
        if (! $member) {
            throw new AccountingValidationException("User #{$userId} does not belong to company #{$companyId}.");
        }

        $user = User::query()->lockForUpdate()->findOrFail($userId);
        $user->update([
            'name' => "Redacted User ({$token})",
            'email' => strtolower($token).'@redacted.invalid',
        ]);
        DB::table('company_users')->where('id', $member->id)->update(['is_active' => false]);

        return ['name', 'email', 'company_membership'];
    }
}
