<?php

declare(strict_types=1);

namespace App\Domains\Parties\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Governance\Services\AuditLogService;
use App\Domains\Organization\Models\Company;
use App\Domains\Parties\Models\Party;
use App\Domains\Parties\Models\PartyAddress;
use App\Domains\Parties\Models\PartyPortalToken;
use Illuminate\Support\Facades\DB;

/**
 * Manages Customer & Vendor Party Masters, GSTIN/MSME profiles, multi-addresses, and portal tokens.
 */
final class PartyService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * @param list<array{address_type?:string,label?:string,line1:string,line2?:string|null,city?:string|null,state_code:string,postal_code?:string|null,gstin?:string|null,is_default_billing?:bool,is_default_shipping?:bool}> $addresses
     */
    public function createParty(
        int $companyId,
        string $partyType,
        string $code,
        string $name,
        ?string $legalName = null,
        ?string $gstin = null,
        ?string $pan = null,
        string $gstRegistrationType = 'REGULAR',
        ?string $placeOfSupplyState = null,
        ?string $email = null,
        ?string $phone = null,
        int $creditLimitMinor = 0,
        int $creditDays = 0,
        string $creditControlMode = 'WARN',
        int $interestRateBps = 0,
        string $interestMethod = 'NONE',
        int $graceDays = 0,
        bool $isMsme = false,
        string $msmeType = 'NONE',
        ?string $udyamNumber = null,
        ?string $salesmanCode = null,
        ?string $routeName = null,
        ?int $accountId = null,
        array $addresses = [],
        string $actor = 'system',
    ): Party {
        $type = strtoupper(trim($partyType));
        if (! in_array($type, ['CUSTOMER', 'VENDOR', 'BOTH'], true)) {
            throw new AccountingValidationException("Invalid party_type: {$partyType}");
        }

        $cleanCode = strtoupper(trim($code));
        $cleanName = trim($name);
        if ($cleanCode === '' || $cleanName === '') {
            throw new AccountingValidationException('Party code and name are required.');
        }

        $cleanGstin = $gstin !== null && trim($gstin) !== '' ? strtoupper(trim($gstin)) : null;
        if ($cleanGstin !== null && ! preg_match('/^[0-9]{2}[A-Z0-9]{13}$/', $cleanGstin)) {
            throw new AccountingValidationException("Invalid GSTIN format: {$cleanGstin}");
        }

        return DB::transaction(function () use (
            $companyId, $type, $cleanCode, $cleanName, $legalName, $cleanGstin, $pan,
            $gstRegistrationType, $placeOfSupplyState, $email, $phone, $creditLimitMinor,
            $creditDays, $creditControlMode, $interestRateBps, $interestMethod, $graceDays,
            $isMsme, $msmeType, $udyamNumber, $salesmanCode, $routeName, $accountId,
            $addresses, $actor
        ): Party {
            $company = Company::query()->findOrFail($companyId);

            $resolvedState = $placeOfSupplyState !== null && trim($placeOfSupplyState) !== ''
                ? trim($placeOfSupplyState)
                : ($cleanGstin !== null ? substr($cleanGstin, 0, 2) : $company->state_code);
            $resolvedPan = $pan !== null && trim($pan) !== ''
                ? strtoupper(trim($pan))
                : ($cleanGstin !== null ? substr($cleanGstin, 2, 10) : null);

            $resolvedAccountId = $accountId;
            if ($resolvedAccountId !== null) {
                Account::query()->where('company_id', $companyId)->findOrFail($resolvedAccountId);
            } else {
                $groupCode = $type === 'VENDOR' ? 'SUNDRY_CR' : 'SUNDRY_DR';
                $group = AccountGroup::query()
                    ->where('company_id', $companyId)
                    ->where('code', $groupCode)
                    ->firstOrFail();

                $ledgerAccount = $this->ledger->createAccount(
                    companyId: $companyId,
                    groupId: $group->id,
                    code: "PTY-{$cleanCode}",
                    name: "{$cleanName} ({$cleanCode})",
                    accountSubtype: $type === 'VENDOR' ? 'VENDOR' : 'CUSTOMER',
                    actor: $actor,
                );
                $resolvedAccountId = $ledgerAccount->id;
            }

            $msmeResolvedType = $isMsme ? strtoupper(trim($msmeType === 'NONE' ? 'MICRO' : $msmeType)) : 'NONE';

            $party = Party::query()->create([
                'company_id' => $companyId,
                'account_id' => $resolvedAccountId,
                'party_type' => $type,
                'code' => $cleanCode,
                'name' => $cleanName,
                'legal_name' => $legalName ? trim($legalName) : $cleanName,
                'gstin' => $cleanGstin,
                'pan' => $resolvedPan,
                'gst_registration_type' => strtoupper(trim($gstRegistrationType)),
                'place_of_supply_state' => $resolvedState,
                'email' => $email ? trim($email) : null,
                'phone' => $phone ? trim($phone) : null,
                'credit_limit_minor' => $creditLimitMinor,
                'credit_days' => $creditDays,
                'credit_control_mode' => strtoupper(trim($creditControlMode)),
                'interest_rate_bps' => $interestRateBps,
                'interest_method' => strtoupper(trim($interestMethod)),
                'grace_days' => $graceDays,
                'is_msme' => $isMsme,
                'msme_type' => $msmeResolvedType,
                'udyam_number' => $udyamNumber ? strtoupper(trim($udyamNumber)) : null,
                'salesman_code' => $salesmanCode ? strtoupper(trim($salesmanCode)) : null,
                'route_name' => $routeName ? trim($routeName) : null,
                'is_active' => true,
            ]);

            foreach ($addresses as $addr) {
                PartyAddress::query()->create([
                    'party_id' => $party->id,
                    'address_type' => strtoupper($addr['address_type'] ?? 'BOTH'),
                    'label' => $addr['label'] ?? 'Primary',
                    'line1' => trim($addr['line1']),
                    'line2' => isset($addr['line2']) ? trim($addr['line2']) : null,
                    'city' => isset($addr['city']) ? trim($addr['city']) : null,
                    'state_code' => trim($addr['state_code']),
                    'postal_code' => $addr['postal_code'] ?? null,
                    'gstin' => isset($addr['gstin']) ? strtoupper(trim($addr['gstin'])) : $cleanGstin,
                    'is_default_billing' => (bool) ($addr['is_default_billing'] ?? false),
                    'is_default_shipping' => (bool) ($addr['is_default_shipping'] ?? false),
                ]);
            }

            $fresh = $party->fresh(['account', 'addresses']);
            $this->auditLog->append($companyId, 'PARTY', $fresh->id, 'CREATE', $actor, after: $fresh->toArray());

            return $fresh;
        });
    }

    /**
     * Issue a secure scoped token for the Customer/Vendor Self-Service Portal.
     *
     * @return array{token: string, record: PartyPortalToken}
     */
    public function issuePortalToken(
        int $companyId,
        int $partyId,
        string $label = 'Client Portal',
        bool $canAcceptQuotes = true,
        ?string $expiresAt = null,
        string $actor = 'system',
    ): array {
        Party::query()->where('company_id', $companyId)->findOrFail($partyId);
        $plain = bin2hex(random_bytes(24));

        $record = PartyPortalToken::query()->create([
            'company_id' => $companyId,
            'party_id' => $partyId,
            'token_hash' => hash('sha256', $plain),
            'label' => $label,
            'can_accept_quotes' => $canAcceptQuotes,
            'expires_at' => $expiresAt,
            'is_active' => true,
        ]);

        $this->auditLog->append($companyId, 'PARTY_PORTAL_TOKEN', $record->id, 'CREATE', $actor, after: [
            'party_id' => $partyId,
            'label' => $label,
        ]);

        return ['token' => $plain, 'record' => $record];
    }
}
