<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Assets\Services\FixedAssetService;
use App\Domains\Banking\Models\BankAccount;
use App\Domains\Banking\Services\BankAccountAndStatementService;
use App\Domains\Banking\Services\BankReconciliationService;
use App\Domains\Banking\Services\ChequeAndUpiService;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Governance\Services\UdfAttachmentPrintService;
use App\Domains\Inventory\Models\Godown;
use App\Domains\Inventory\Services\InventoryService;
use App\Domains\Organization\Models\Branch;
use App\Domains\Organization\Models\Company;
use App\Domains\Organization\Models\FinancialYear;
use App\Domains\Parties\Services\BillSettlementService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Domains\Payroll\Services\PayrollRunService;
use App\Domains\Payroll\Services\PayrollStatutoryEngine;
use App\Domains\Taxation\Services\EInvoiceAndEwayService;
use App\Domains\Taxation\Services\GstReturnService;
use App\Domains\Taxation\Services\TdsTcsService;
use App\Http\Controllers\Controller;
use App\Support\Money;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Handles Pro Mode ERP web-session actions across Reports, Documents, Parties,
 * Tax (GST/GSTR-2B/TDS), Banking/BRS/Cheques, Fixed Assets, Payroll, and Governance.
 */
final class ProActionsController extends Controller
{
    /**
     * @return array{company: Company, branch: Branch, fy: FinancialYear}
     */
    private function resolveContext(Request $request, TenantContext $ctx): array
    {
        $resolved = $ctx->resolveForRequest($request);
        $company = $resolved['company'];
        $branch = $resolved['branch'];
        $fy = $resolved['fy'];
        abort_unless($company && $branch && $fy, 403, 'No active company context.');

        if ($request->filled('company_id')) {
            abort_unless((int) $request->input('company_id') === $company->id, 403, 'Company context mismatch.');
        }

        return ['company' => $company, 'branch' => $branch, 'fy' => $fy];
    }

    public function ledgerStatement(
        Request $request,
        int $accountId,
        TenantContext $ctx,
        FinancialReportService $reports,
    ): JsonResponse {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);
        $fyId = (int) ($request->query('financial_year_id') ?: $fy->id);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        $data = $reports->getLedgerStatement(
            companyId: $company->id,
            financialYearId: $fyId,
            accountId: $accountId,
            fromDate: $request->query('from_date') ? (string) $request->query('from_date') : null,
            toDate: $request->query('to_date') ? (string) $request->query('to_date') : null,
            branchId: $branchId,
        );

        return response()->json(['data' => $data]);
    }

    public function postDocument(
        Request $request,
        int $documentId,
        TenantContext $ctx,
        CommercialPipelineService $pipeline,
        RbacAndApprovalService $rbac,
    ): RedirectResponse {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);
        $actor = $this->actorEmail($request);
        $overrideRequested = $request->boolean('credit_override') || $request->filled('credit_override_by');

        try {
            if ($overrideRequested && ! $request->user()?->is_super_admin) {
                $rbac->assertAuthorized($company->id, $actor, 'parties.override_credit', $branch->id);
            }

            $doc = $pipeline->postDocument(
                companyId: $company->id,
                documentId: $documentId,
                creditOverrideBy: $overrideRequested ? $actor : null,
                actor: $actor,
            );

            return back()->with('flash', "Posted {$doc->doc_no} to GL.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function printDocument(
        Request $request,
        int $documentId,
        TenantContext $ctx,
        UdfAttachmentPrintService $uap,
    ): JsonResponse|Response {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $rendered = $uap->renderCommercialDocumentPrint(
            companyId: $company->id,
            documentId: $documentId,
            templateCode: $request->query('template_code') ? (string) $request->query('template_code') : null,
        );

        if ($request->wantsJson() || $request->query('format') === 'json') {
            return response()->json(['data' => $rendered]);
        }

        return response((string) ($rendered['html'] ?? ''), 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function generateEwayBill(
        Request $request,
        int $documentId,
        TenantContext $ctx,
        EInvoiceAndEwayService $einv,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'vehicle_no' => ['required', 'string', 'max:24'],
            'distance_km' => ['required', 'integer', 'min:1', 'max:5000'],
            'transport_mode' => ['required', 'in:ROAD,RAIL,AIR,SHIP'],
        ]);

        try {
            $ewb = $einv->generateEWayBill(
                companyId: $company->id,
                documentId: $documentId,
                vehicleNo: $data['vehicle_no'],
                distanceKm: (int) $data['distance_km'],
                transportMode: $data['transport_mode'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Generated E-Way Bill {$ewb->ewb_no} (Vehicle {$ewb->vehicle_no}).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function issuePartyPortalToken(
        Request $request,
        int $partyId,
        TenantContext $ctx,
        PartyService $parties,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        try {
            $issued = $parties->issuePortalToken(
                companyId: $company->id,
                partyId: $partyId,
                label: (string) $request->input('label', 'Client Portal'),
                canAcceptQuotes: (bool) $request->input('can_accept_quotes', true),
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Portal token issued: {$issued['token']}");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['party' => $e->getMessage()]);
        }
    }

    public function exportTaxReturn(
        Request $request,
        string $type,
        TenantContext $ctx,
        GstReturnService $gst,
    ): JsonResponse {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);
        abort_unless(in_array($type, ['gstr1', 'gstr3b'], true), 404);

        $defaultPeriod = $fy->start_date->format('mY');
        $returnPeriod = preg_replace('/[^0-9]/', '', (string) $request->query('return_period', $defaultPeriod)) ?: $defaultPeriod;
        $fromDate = (string) ($request->query('from_date') ?: $fy->start_date->format('Y-m-d'));
        $toDate = (string) ($request->query('to_date') ?: $fy->end_date->format('Y-m-d'));

        $payload = $type === 'gstr1'
            ? $gst->generateGstr1($company->id, $branch->id, $fromDate, $toDate, $returnPeriod)
            : $gst->generateGstr3b($company->id, $branch->id, $fromDate, $toDate, $returnPeriod);

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="'.$type.'-'.$returnPeriod.'.json"',
        ]);
    }

    public function importGstr2b(Request $request, TenantContext $ctx, GstReturnService $gst): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'return_period' => ['required', 'string', 'max:10'],
            'entries_json' => ['required', 'string'],
        ]);

        $entries = json_decode($data['entries_json'], true);
        if (! is_array($entries) || count($entries) === 0) {
            return back()->withErrors(['tax' => 'Provide a valid non-empty JSON array of GSTR-2B entries.']);
        }

        try {
            $res = $gst->importGstr2b($company->id, $branch->id, $data['return_period'], $entries);

            return back()->with('flash', 'Imported '.count($res['entries'] ?? $res).' GSTR-2B entries.');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function reconcileGstr2b(Request $request, TenantContext $ctx, GstReturnService $gst): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'return_period' => ['required', 'string', 'max:10'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $res = $gst->reconcileGstr2b(
                companyId: $company->id,
                branchId: $branch->id,
                returnPeriod: $data['return_period'],
                fromDate: $data['from_date'],
                toDate: $data['to_date'],
            );
            $matched = (int) ($res['summary']['matched'] ?? $res['matched_count'] ?? 0);

            return back()->with('flash', "GSTR-2B reconciliation complete ({$matched} matched).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function deductTds(Request $request, TenantContext $ctx, TdsTcsService $tds): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'party_id' => ['required', 'integer'],
            'section_code' => ['required', 'string', 'max:20'],
            'gross_amount' => ['required', 'string'],
            'deduction_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $entry = $tds->deductTdsOrCollectTcs(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                partyId: (int) $data['party_id'],
                sectionCode: $data['section_code'],
                grossAmountMinor: Money::toMinor($data['gross_amount']),
                deductionDate: $data['deduction_date'],
                enforceThresholds: true,
                actor: $this->actorEmail($request),
            );

            if (! $entry) {
                return back()->with('flash', "Amount is below {$data['section_code']} threshold; no TDS deducted.");
            }

            return back()->with('flash', "TDS {$entry->tax_type} of INR ".Money::fromMinor($entry->tax_minor).' posted.');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function payTdsChallan(Request $request, TenantContext $ctx, TdsTcsService $tds): RedirectResponse
    {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'challan_no' => ['required', 'string', 'max:40'],
            'bsr_code' => ['required', 'string', 'max:20'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'section_code' => ['required', 'string', 'max:20'],
            'tds_entry_ids' => ['required', 'array', 'min:1'],
            'tds_entry_ids.*' => ['integer'],
            'bank_account_id' => ['required', 'integer'],
        ]);

        try {
            $bank = BankAccount::query()->where('company_id', $company->id)->find((int) $data['bank_account_id']);
            $bankLedgerId = $bank?->account_id ?: (int) $data['bank_account_id'];
            abort_unless(
                Account::query()->where('company_id', $company->id)->where('id', $bankLedgerId)->exists(),
                422,
                'Invalid bank ledger account.'
            );

            $challan = $tds->recordChallanPayment(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                challanNo: $data['challan_no'],
                bsrCode: $data['bsr_code'],
                paymentDate: $data['payment_date'],
                sectionCode: $data['section_code'],
                tdsEntryIds: array_map('intval', $data['tds_entry_ids']),
                bankAccountId: $bankLedgerId,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Recorded ITNS 281 Challan {$challan->challan_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function registerBankAccount(
        Request $request,
        TenantContext $ctx,
        BankAccountAndStatementService $banks,
    ): RedirectResponse {
        ['company' => $company, 'branch' => $branch] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:48'],
            'ifsc_code' => ['nullable', 'string', 'max:20'],
            'account_id' => ['nullable', 'integer'],
            'account_type' => ['required', 'in:CURRENT,SAVINGS,CC_OD,ESCROW'],
            'upi_vpa' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $acc = $banks->registerBankAccount(
                companyId: $company->id,
                bankName: $data['bank_name'],
                accountNumber: $data['account_number'],
                accountId: ! empty($data['account_id']) ? (int) $data['account_id'] : null,
                branchId: $branch->id,
                ifscCode: $data['ifsc_code'] ?? null,
                accountType: $data['account_type'],
                upiVpa: $data['upi_vpa'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Registered bank account {$acc->bank_name}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function importBankStatement(
        Request $request,
        TenantContext $ctx,
        BankAccountAndStatementService $banks,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'format' => ['required', 'in:CSV,OFX,XLSX'],
            'mapper_id' => ['nullable', 'integer'],
            'content' => ['nullable', 'string'],
            'statement_file' => ['nullable', 'file', 'max:10240'],
            'file_name' => ['nullable', 'string', 'max:180'],
        ]);

        $rawContent = $request->hasFile('statement_file')
            ? (string) $request->file('statement_file')->get()
            : (string) ($data['content'] ?? '');

        if ($rawContent === '') {
            return back()->withErrors(['banking' => 'Upload a statement file or paste CSV/OFX content.']);
        }

        try {
            $res = $banks->importStatementContent(
                companyId: $company->id,
                bankAccountId: (int) $data['bank_account_id'],
                format: $data['format'],
                content: $rawContent,
                mapperId: ! empty($data['mapper_id']) ? (int) $data['mapper_id'] : null,
                fileName: $data['file_name'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with(
                'flash',
                "Imported {$res['imported_count']} statement lines ({$res['skipped_duplicates']} duplicates skipped)."
            );
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function manualMatchBankLine(
        Request $request,
        int $lineId,
        TenantContext $ctx,
        BankReconciliationService $brs,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'ledger_entry_id' => ['required', 'integer'],
        ]);

        try {
            $brs->manualMatch($company->id, $lineId, (int) $data['ledger_entry_id'], $this->actorEmail($request));

            return back()->with('flash', "Matched statement line #{$lineId} to ledger entry.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function unmatchBankLine(
        Request $request,
        int $lineId,
        TenantContext $ctx,
        BankReconciliationService $brs,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        try {
            $brs->unmatch($company->id, $lineId, $this->actorEmail($request));

            return back()->with('flash', "Unmatched statement line #{$lineId}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function bounceCheque(
        Request $request,
        int $chequeId,
        TenantContext $ctx,
        ChequeAndUpiService $chequeUpi,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'bounced_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:200'],
            'bank_charges' => ['nullable', 'string'],
        ]);

        try {
            $cheque = $chequeUpi->bounceCheque(
                companyId: $company->id,
                chequeId: $chequeId,
                bouncedDate: $data['bounced_date'],
                reason: $data['reason'] ?? 'Insufficient Funds / Refer to Drawer',
                bankChargesMinor: Money::toMinor((string) ($data['bank_charges'] ?? '0')),
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Cheque {$cheque->cheque_no} marked BOUNCED and reversed.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function seedAssetCategories(
        Request $request,
        TenantContext $ctx,
        FixedAssetService $fa,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $cats = $fa->seedStandardCategories($company->id);

        return back()->with('flash', 'Seeded '.count($cats).' Schedule II / IT Act asset categories.');
    }

    public function transferAsset(
        Request $request,
        int $assetId,
        TenantContext $ctx,
        FixedAssetService $fa,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'to_branch_id' => ['required', 'integer'],
            'to_location' => ['nullable', 'string', 'max:150'],
            'remarks' => ['nullable', 'string', 'max:250'],
        ]);

        try {
            $fa->transferAsset(
                companyId: $company->id,
                assetId: $assetId,
                movementDate: $data['movement_date'],
                toBranchId: (int) $data['to_branch_id'],
                toLocation: $data['to_location'] ?? null,
                remarks: $data['remarks'] ?? 'Inter-branch transfer',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Transferred asset #{$assetId} to selected branch.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['assets' => $e->getMessage()]);
        }
    }

    public function seedPayHeads(
        Request $request,
        TenantContext $ctx,
        PayrollStatutoryEngine $engine,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $heads = $engine->seedStandardPayHeads($company->id);

        return back()->with('flash', 'Seeded '.count($heads).' standard statutory pay heads.');
    }

    public function recordAttendance(
        Request $request,
        TenantContext $ctx,
        PayrollRunService $payroll,
    ): RedirectResponse {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'pay_period' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'calendar_days' => ['required', 'integer', 'min:1', 'max:31'],
            'days_worked' => ['required', 'numeric', 'min:0', 'max:31'],
            'lop_days' => ['nullable', 'numeric', 'min:0', 'max:31'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0'],
            'overtime_rate' => ['nullable', 'string'],
        ]);

        try {
            $payroll->recordAttendance(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                employeeId: (int) $data['employee_id'],
                payPeriod: $data['pay_period'],
                calendarDays: (int) $data['calendar_days'],
                daysWorked: $data['days_worked'],
                lopDays: $data['lop_days'] ?? 0,
                overtimeHours: $data['overtime_hours'] ?? 0,
                overtimeRateMinor: Money::toMinor((string) ($data['overtime_rate'] ?? '0')),
            );

            return back()->with('flash', "Saved attendance for {$data['pay_period']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function remitPayrollStatutory(
        Request $request,
        TenantContext $ctx,
        PayrollRunService $payroll,
    ): RedirectResponse {
        ['company' => $company, 'branch' => $branch, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'statutory_type' => ['required', 'in:EPF,ESIC,PT,TDS_192'],
            'amount' => ['required', 'string'],
            'bank_ledger_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'challan_ref' => ['required', 'string', 'max:60'],
        ]);

        try {
            abort_unless(
                Account::query()->where('company_id', $company->id)->where('id', (int) $data['bank_ledger_account_id'])->exists(),
                422,
                'Invalid bank ledger account.'
            );

            $payroll->remitStatutoryDues(
                companyId: $company->id,
                branchId: $branch->id,
                financialYearId: $fy->id,
                statutoryType: $data['statutory_type'],
                amountMinor: Money::toMinor($data['amount']),
                bankLedgerAccountId: (int) $data['bank_ledger_account_id'],
                paymentDate: $data['payment_date'],
                challanRef: $data['challan_ref'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Remitted {$data['statutory_type']} challan {$data['challan_ref']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['payroll' => $e->getMessage()]);
        }
    }

    public function seedRoles(Request $request, TenantContext $ctx, RbacAndApprovalService $rbac): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $roles = $rbac->seedStandardRoles($company->id);

        return back()->with('flash', 'Seeded '.count($roles).' RBAC roles.');
    }

    public function assignRole(Request $request, TenantContext $ctx, RbacAndApprovalService $rbac): RedirectResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'actor_identifier' => ['required', 'string', 'max:150'],
            'role_code' => ['required', 'string', 'max:40'],
        ]);

        try {
            $rbac->assignUserRole(
                companyId: $company->id,
                actorIdentifier: $data['actor_identifier'],
                roleCode: $data['role_code'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Assigned {$data['role_code']} to {$data['actor_identifier']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function addApprovalRule(
        Request $request,
        TenantContext $ctx,
        RbacAndApprovalService $rbac,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:48'],
            'min_amount' => ['required', 'string'],
            'required_role_code' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            $rbac->addApprovalRule(
                companyId: $company->id,
                entityType: $data['entity_type'],
                minAmountMinor: Money::toMinor($data['min_amount']),
                requiredRoleCode: $data['required_role_code'] ?? 'APPROVER',
            );

            return back()->with('flash', "Added Maker-Checker rule for {$data['entity_type']}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function registerWebhook(
        Request $request,
        TenantContext $ctx,
        IntegrationBackupMigrationService $int,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'target_url' => ['required', 'url', 'max:300'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', 'max:80'],
        ]);

        $hook = $int->registerWebhook($company->id, $data['name'], $data['target_url'], $data['events']);

        return back()->with('flash', "Webhook {$hook->name} registered.");
    }

    public function savePrintTemplate(
        Request $request,
        TenantContext $ctx,
        UdfAttachmentPrintService $uap,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'template_code' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:120'],
            'doc_type' => ['required', 'string', 'max:40'],
            'paper_size' => ['required', 'in:A4,A5,THERMAL_80MM'],
            'style_json' => ['nullable', 'array'],
        ]);

        $tpl = $uap->savePrintTemplate($company->id, $data);

        return back()->with('flash', "Saved print template {$tpl->name}.");
    }

    public function importPartiesCsv(
        Request $request,
        TenantContext $ctx,
        IntegrationBackupMigrationService $int,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'csv_content' => ['required', 'string'],
        ]);

        try {
            $res = $int->importPartiesCsv($company->id, $data['csv_content'], 'parties_import.csv', $this->actorEmail($request));

            return back()->with('flash', "Imported {$res['created_count']} parties ({$res['skipped_count']} skipped).");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['enterprise' => $e->getMessage()]);
        }
    }

    public function verifyBackup(
        Request $request,
        int $backupId,
        TenantContext $ctx,
        IntegrationBackupMigrationService $int,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $res = $int->verifyBackupIntegrity($company->id, $backupId);

        if ($res['valid'] ?? false) {
            return back()->with('flash', "Backup #{$backupId} SHA-256 verified OK.");
        }

        return back()->withErrors(['enterprise' => $res['reason'] ?? 'Backup integrity check failed.']);
    }

    public function downloadBackup(Request $request, int $backupId, TenantContext $ctx): BinaryFileResponse
    {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $backup = DatabaseBackup::query()->where('company_id', $company->id)->findOrFail($backupId);
        abort_unless(file_exists($backup->file_path), 404, 'Backup file not found.');

        return response()->download($backup->file_path, basename($backup->file_path));
    }

    public function updateDraftDocument(
        Request $request,
        int $documentId,
        TenantContext $ctx,
        CommercialPipelineService $pipeline,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        $data = $request->validate([
            'doc_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.godown_id' => ['nullable', 'integer'],
            'lines.*.description' => ['required', 'string', 'max:300'],
            'lines.*.hsn_sac' => ['nullable', 'string', 'max:20'],
            'lines.*.quantity' => ['required', 'string'],
            'lines.*.unit_price' => ['required', 'string'],
            'lines.*.gst_rate_pct' => ['required', 'string'],
        ]);

        try {
            $defaultGodownId = Godown::query()
                ->where('company_id', $company->id)
                ->orderByDesc('is_default')
                ->value('id');

            $lines = array_map(function (array $line) use ($defaultGodownId): array {
                $itemId = ! empty($line['item_id']) ? (int) $line['item_id'] : null;
                $godownId = ! empty($line['godown_id']) ? (int) $line['godown_id'] : $defaultGodownId;

                return [
                    'item_id' => $itemId,
                    'godown_id' => $itemId ? $godownId : null,
                    'description' => $line['description'],
                    'hsn_sac' => $line['hsn_sac'] ?? null,
                    'quantity' => $line['quantity'],
                    'unit_price_minor' => Money::toMinor((string) $line['unit_price']),
                    'gst_rate_bps' => (int) round((float) $line['gst_rate_pct'] * 100),
                ];
            }, $data['lines']);

            $doc = $pipeline->updateDraftDocument(
                companyId: $company->id,
                documentId: $documentId,
                docDate: $data['doc_date'],
                lines: $lines,
                notes: $data['notes'] ?? null,
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Updated draft {$doc->doc_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function cancelDocument(
        Request $request,
        int $documentId,
        TenantContext $ctx,
        CommercialPipelineService $pipeline,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $doc = $pipeline->cancelDocument(
                companyId: $company->id,
                documentId: $documentId,
                reason: $data['reason'] ?? 'Cancelled by user',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Cancelled {$doc->doc_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['document' => $e->getMessage()]);
        }
    }

    public function updateEwayBillVehicle(
        Request $request,
        int $ewbId,
        TenantContext $ctx,
        EInvoiceAndEwayService $ei,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $data = $request->validate([
            'vehicle_no' => ['required', 'string', 'max:30'],
            'transport_mode' => ['nullable', 'in:ROAD,RAIL,AIR,SHIP'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $ewb = $ei->updateEwayBillVehicle(
                companyId: $company->id,
                ewbId: $ewbId,
                vehicleNo: $data['vehicle_no'],
                transportMode: $data['transport_mode'] ?? 'ROAD',
                reason: $data['reason'] ?? 'Part-B Vehicle Update',
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Updated E-Way Bill {$ewb->ewb_no} vehicle to {$ewb->vehicle_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function cancelEwayBill(
        Request $request,
        int $ewbId,
        TenantContext $ctx,
        EInvoiceAndEwayService $ei,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:200'],
        ]);

        try {
            $ewb = $ei->cancelEwayBill(
                companyId: $company->id,
                ewbId: $ewbId,
                reason: $data['reason'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Cancelled E-Way Bill {$ewb->ewb_no}.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function toggleGstr2bItc(
        Request $request,
        int $entryId,
        TenantContext $ctx,
        GstReturnService $gst,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);

        try {
            $entry = $gst->toggleGstr2bItc($company->id, $entryId);

            return back()->with('flash', "GSTR-2B {$entry->invoice_no} ITC ".($entry->itc_eligible ? 'eligible' : 'ineligible').'.');
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
    }

    public function depositCheque(
        Request $request,
        int $chequeId,
        TenantContext $ctx,
        ChequeAndUpiService $chequeUpi,
    ): RedirectResponse {
        ['company' => $company] = $this->resolveContext($request, $ctx);
        $data = $request->validate([
            'deposit_date' => ['required', 'date_format:Y-m-d'],
        ]);

        try {
            $cheque = $chequeUpi->depositCheque(
                companyId: $company->id,
                chequeId: $chequeId,
                depositDate: $data['deposit_date'],
                actor: $this->actorEmail($request),
            );

            return back()->with('flash', "Cheque {$cheque->cheque_no} marked DEPOSITED.");
        } catch (AccountingException|\Throwable $e) {
            return back()->withErrors(['banking' => $e->getMessage()]);
        }
    }

    public function exportReportCsv(
        Request $request,
        string $type,
        TenantContext $ctx,
        FinancialReportService $reports,
        BillSettlementService $settlements,
        InventoryService $inv,
        TdsTcsService $tds,
    ): StreamedResponse {
        ['company' => $company, 'fy' => $fy] = $this->resolveContext($request, $ctx);

        $fromDate = $request->query('from_date') ? (string) $request->query('from_date') : null;
        $toDate = $request->query('to_date') ? (string) $request->query('to_date') : null;
        $asOfDate = $request->query('as_of_date') ? (string) $request->query('as_of_date') : null;

        [$headers, $rows] = match ($type) {
            'daybook' => [
                ['Voucher No', 'Date', 'Type', 'Status', 'Reference', 'Narration', 'Total Debit', 'Total Credit'],
                array_map(fn (array $r) => [
                    $r['voucher_no'],
                    $r['voucher_date'],
                    $r['voucher_type'],
                    $r['status'],
                    $r['reference_no'] ?? '',
                    $r['narration'] ?? '',
                    Money::fromMinor((int) $r['total_dr_minor']),
                    Money::fromMinor((int) $r['total_cr_minor']),
                ], $reports->getDayBook($company->id, $fy->id, $fromDate, $toDate)),
            ],
            'trial' => (function () use ($reports, $company, $fy, $fromDate, $toDate): array {
                $tb = $reports->getTrialBalance($company->id, $fy->id, $fromDate, $toDate);
                $rows = array_map(fn (array $a) => [
                    $a['code'],
                    $a['name'],
                    $a['group_name'],
                    $a['root_type'],
                    Money::fromMinor((int) $a['opening_dr_minor']),
                    Money::fromMinor((int) $a['opening_cr_minor']),
                    Money::fromMinor((int) $a['period_dr_minor']),
                    Money::fromMinor((int) $a['period_cr_minor']),
                    Money::fromMinor((int) $a['closing_dr_minor']),
                    Money::fromMinor((int) $a['closing_cr_minor']),
                ], $tb['accounts']);

                return [['Code', 'Account', 'Group', 'Root Type', 'Opening Dr', 'Opening Cr', 'Period Dr', 'Period Cr', 'Closing Dr', 'Closing Cr'], $rows];
            })(),
            'pnl' => (function () use ($reports, $company, $fy, $fromDate, $toDate): array {
                $pnl = $reports->getProfitAndLoss($company->id, $fy->id, $fromDate, $toDate);
                $rows = [];
                foreach ([
                    ['Direct Income', $pnl['trading']['direct_incomes']],
                    ['Direct Expense', $pnl['trading']['direct_expenses']],
                    ['Indirect Income', $pnl['indirect']['indirect_incomes']],
                    ['Indirect Expense', $pnl['indirect']['indirect_expenses']],
                ] as [$section, $items]) {
                    foreach ($items as $item) {
                        $rows[] = [$section, $item['code'], $item['name'], $item['group_name'], Money::fromMinor((int) $item['amount_minor'])];
                    }
                }
                $rows[] = ['Summary', '', 'Opening Stock', '', Money::fromMinor((int) $pnl['trading']['opening_stock_minor'])];
                $rows[] = ['Summary', '', 'Closing Stock', '', Money::fromMinor((int) $pnl['trading']['closing_stock_minor'])];
                $rows[] = ['Summary', '', 'Gross Profit', '', Money::fromMinor((int) $pnl['trading']['gross_profit_minor'])];
                $rows[] = ['Summary', '', 'Net Profit', '', Money::fromMinor((int) $pnl['net_profit_minor'])];

                return [['Section', 'Code', 'Account', 'Group', 'Amount'], $rows];
            })(),
            'bs' => (function () use ($reports, $company, $fy, $asOfDate): array {
                $bs = $reports->getBalanceSheet($company->id, $fy->id, $asOfDate);
                $rows = [];
                foreach ([['Asset', $bs['assets']], ['Liability', $bs['liabilities']], ['Equity', $bs['equity']]] as [$section, $items]) {
                    foreach ($items as $item) {
                        $rows[] = [$section, $item['code'], $item['name'], $item['group_name'], Money::fromMinor((int) $item['amount_minor'])];
                    }
                }
                $rows[] = ['Summary', '', 'Total Assets', '', Money::fromMinor((int) $bs['total_assets_minor'])];
                $rows[] = ['Summary', '', 'Total Liabilities & Equity', '', Money::fromMinor((int) $bs['total_liabilities_and_equity_minor'])];

                return [['Section', 'Code', 'Account', 'Group', 'Amount'], $rows];
            })(),
            'aging' => (function () use ($settlements, $company, $request, $asOfDate): array {
                $partyType = strtoupper((string) $request->query('party_type', 'CUSTOMER'));
                $rep = $settlements->getAgingReport($company->id, $partyType === 'VENDOR' ? 'VENDOR' : 'CUSTOMER', $asOfDate);
                $rows = array_map(fn (array $b) => [
                    $b['doc_no'],
                    $b['doc_date'],
                    $b['due_date'],
                    $b['party_name'],
                    $b['bucket'],
                    Money::fromMinor((int) $b['grand_total_minor']),
                    Money::fromMinor((int) $b['settled_minor']),
                    Money::fromMinor((int) $b['unpaid_minor']),
                    (string) $b['days_overdue'],
                ], $rep['bills']);

                return [['Doc No', 'Doc Date', 'Due Date', 'Party', 'Bucket', 'Grand Total', 'Settled', 'Unpaid', 'Days Overdue'], $rows];
            })(),
            'stock' => (function () use ($inv, $company): array {
                $rep = $inv->getStockSummary($company->id);
                $rows = array_map(fn (array $i) => [
                    $i['sku'],
                    $i['name'],
                    $i['valuation_method'],
                    $i['unit_code'],
                    (string) $i['qty_on_hand'],
                    Money::fromMinor((int) $i['avg_unit_cost_minor']),
                    Money::fromMinor((int) $i['valuation_minor']),
                    $i['below_reorder'] ? 'YES' : 'NO',
                ], $rep['items']);

                return [['SKU', 'Item Name', 'Method', 'Unit', 'Qty On Hand', 'Avg Unit Cost', 'Valuation', 'Below Reorder'], $rows];
            })(),
            'form26q' => (function () use ($tds, $company, $fy, $request): array {
                $quarter = strtoupper((string) $request->query('quarter', 'Q1'));
                $rep = $tds->generateForm26qSummary($company->id, $fy->id, in_array($quarter, ['Q1', 'Q2', 'Q3', 'Q4'], true) ? $quarter : 'Q1');
                $rows = array_map(fn (array $d) => [
                    $rep['quarter'],
                    (string) $d['deduction_date'],
                    (string) $d['section_code'],
                    (string) $d['deductee_name'],
                    (string) ($d['deductee_pan'] ?? ''),
                    Money::fromMinor((int) $d['gross_amount_minor']),
                    number_format(((int) $d['applied_rate_bps']) / 100, 2),
                    Money::fromMinor((int) $d['tax_minor']),
                    (string) $d['status'],
                    (string) ($d['challan_no'] ?? ''),
                    (string) ($d['bsr_code'] ?? ''),
                ], $rep['deductees']);

                return [['Quarter', 'Deduction Date', 'Section', 'Deductee', 'PAN', 'Gross Amount', 'Rate %', 'TDS Amount', 'Status', 'Challan No', 'BSR Code'], $rows];
            })(),
            default => abort(404, 'Unsupported report export type.'),
        };

        $filename = "ledgercraft_{$type}_".date('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($cell) => $this->sanitizeCsvCell((string) $cell), $row));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function sanitizeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
