<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domains\Accounting\Exceptions\AccountingException;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Governance\Models\BackupDestination;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Models\DpdpErasureRequest;
use App\Domains\Governance\Services\DpdpComplianceService;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Governance\Services\UdfAttachmentPrintService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnterpriseGovernanceController extends Controller
{
    public function openApiSpec(IntegrationBackupMigrationService $int): JsonResponse
    {
        return response()->json($int->generateOpenApiSpec());
    }

    public function seedRoles(int $companyId, RbacAndApprovalService $rbac): JsonResponse
    {
        return response()->json(['data' => array_values($rbac->seedStandardRoles($companyId))], 201);
    }

    public function assignRole(Request $request, int $companyId, RbacAndApprovalService $rbac): JsonResponse
    {
        $data = $request->validate([
            'actor_identifier' => ['required', 'string', 'max:120'],
            'role_code' => ['required', 'string', 'max:48'],
            'allowed_branch_ids' => ['nullable', 'array'],
            'allowed_voucher_types' => ['nullable', 'array'],
        ]);

        return response()->json([
            'data' => $rbac->assignUserRole(
                $companyId,
                $data['actor_identifier'],
                $data['role_code'],
                $data['allowed_branch_ids'] ?? null,
                $data['allowed_voucher_types'] ?? null,
                $this->actorEmail($request),
            ),
        ], 201);
    }

    public function checkPermission(Request $request, int $companyId, RbacAndApprovalService $rbac): JsonResponse
    {
        $data = $request->validate([
            'actor_identifier' => ['required', 'string'],
            'permission' => ['required', 'string'],
            'branch_id' => ['nullable', 'integer'],
            'voucher_type' => ['nullable', 'string'],
            'amount_minor' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'data' => [
                'allowed' => $rbac->checkPermission(
                    $companyId,
                    $data['actor_identifier'],
                    $data['permission'],
                    isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                    $data['voucher_type'] ?? null,
                    isset($data['amount_minor']) ? (int) $data['amount_minor'] : null,
                ),
            ],
        ]);
    }

    public function addApprovalRule(Request $request, int $companyId, RbacAndApprovalService $rbac): JsonResponse
    {
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:48'],
            'min_amount_minor' => ['required', 'integer', 'min:0'],
            'required_role_code' => ['nullable', 'string', 'max:48'],
            'require_checker_diff_from_maker' => ['nullable', 'boolean'],
        ]);

        return response()->json([
            'data' => $rbac->addApprovalRule(
                $companyId,
                $data['entity_type'],
                (int) $data['min_amount_minor'],
                $data['required_role_code'] ?? 'APPROVER',
                (bool) ($data['require_checker_diff_from_maker'] ?? true),
            ),
        ], 201);
    }

    public function submitApproval(Request $request, int $companyId, RbacAndApprovalService $rbac): JsonResponse
    {
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:48'],
            'entity_id' => ['required', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:0'],
            'requested_by' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer'],
            'remarks' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            return response()->json([
                'data' => $rbac->submitApprovalRequest(
                    $companyId,
                    $data['entity_type'],
                    (int) $data['entity_id'],
                    (int) $data['amount_minor'],
                    $this->actorEmail($request),
                    isset($data['branch_id']) ? (int) $data['branch_id'] : null,
                    $data['remarks'] ?? null,
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function reviewApproval(Request $request, int $companyId, int $requestId, RbacAndApprovalService $rbac): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:APPROVED,REJECTED'],
            'reviewer_actor' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            return response()->json([
                'data' => $rbac->reviewApprovalRequest(
                    $companyId,
                    $requestId,
                    $data['decision'],
                    $this->actorEmail($request),
                    $data['remarks'] ?? null,
                ),
            ]);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function auditDiffs(int $companyId, RbacAndApprovalService $rbac): JsonResponse
    {
        return response()->json(['data' => $rbac->getAuditLogDiffs($companyId)]);
    }

    public function defineUdf(Request $request, int $companyId, UdfAttachmentPrintService $uap): JsonResponse
    {
        $data = $request->validate([
            'target_entity' => ['required', 'string', 'max:48'],
            'field_key' => ['required', 'string', 'max:64'],
            'label' => ['required', 'string', 'max:120'],
            'field_type' => ['required', 'in:TEXT,NUMBER,DATE,SELECT,BOOLEAN'],
            'is_required' => ['nullable', 'boolean'],
            'options' => ['nullable', 'array'],
            'default_value' => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => $uap->defineCustomField(
                $companyId,
                $data['target_entity'],
                $data['field_key'],
                $data['label'],
                $data['field_type'],
                (bool) ($data['is_required'] ?? false),
                $data['options'] ?? null,
                $data['default_value'] ?? null,
            ),
        ], 201);
    }

    public function setUdfValues(Request $request, int $companyId, string $entityType, int $entityId, UdfAttachmentPrintService $uap): JsonResponse
    {
        $data = $request->validate(['values' => ['required', 'array']]);

        try {
            return response()->json([
                'data' => $uap->setEntityCustomFields($companyId, $entityType, $entityId, $data['values']),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function storeAttachment(Request $request, int $companyId, UdfAttachmentPrintService $uap): JsonResponse
    {
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:48'],
            'entity_id' => ['required', 'integer'],
            'filename' => ['required', 'string', 'max:255'],
            'mime_type' => ['nullable', 'string', 'max:120'],
            'content_base64' => ['required', 'string'],
        ]);

        $raw = (string) base64_decode($data['content_base64'], true);

        return response()->json([
            'data' => $uap->storeAttachment(
                $companyId,
                $data['entity_type'],
                (int) $data['entity_id'],
                $data['filename'],
                $data['mime_type'] ?? 'application/pdf',
                $raw,
                $this->actorEmail($request),
            ),
        ], 201);
    }

    public function savePrintTemplate(Request $request, int $companyId, UdfAttachmentPrintService $uap): JsonResponse
    {
        $data = $request->validate([
            'template_code' => ['required', 'string', 'max:48'],
            'name' => ['required', 'string', 'max:150'],
            'doc_type' => ['required', 'string', 'max:48'],
            'paper_size' => ['nullable', 'in:A4,A5,THERMAL_80MM,THERMAL_58MM'],
            'is_default' => ['nullable', 'boolean'],
            'style_json' => ['nullable', 'array'],
            'layout_json' => ['nullable', 'array'],
        ]);

        return response()->json(['data' => $uap->savePrintTemplate($companyId, $data)], 201);
    }

    public function renderDocumentPrint(Request $request, int $companyId, int $documentId, UdfAttachmentPrintService $uap): JsonResponse
    {
        return response()->json([
            'data' => $uap->renderCommercialDocumentPrint($companyId, $documentId, $request->query('template_code')),
        ]);
    }

    public function registerWebhook(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'target_url' => ['required', 'url'],
            'events' => ['required', 'array', 'min:1'],
            'secret_key' => ['nullable', 'string'],
        ]);

        return response()->json([
            'data' => $int->registerWebhook($companyId, $data['name'], $data['target_url'], $data['events'], $data['secret_key'] ?? null),
        ], 201);
    }

    public function dispatchWebhook(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        $data = $request->validate([
            'event_name' => ['required', 'string', 'max:64'],
            'payload' => ['required', 'array'],
        ]);

        return response()->json([
            'data' => $int->dispatchWebhookEvent($companyId, $data['event_name'], $data['payload'], sendHttp: false),
        ], 201);
    }

    public function createBackup(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        return response()->json([
            'data' => $int->createCompanyBackup($companyId, $this->actorEmail($request)),
        ], 201);
    }

    public function verifyBackup(int $companyId, int $backupId, IntegrationBackupMigrationService $int): JsonResponse
    {
        return response()->json(['data' => $int->verifyBackupIntegrity($companyId, $backupId)]);
    }

    public function backupProviders(IntegrationBackupMigrationService $int): JsonResponse
    {
        return response()->json(['data' => $int->getSupportedBackupProviders()]);
    }

    public function listBackupDestinations(int $companyId): JsonResponse
    {
        return response()->json([
            'data' => BackupDestination::query()->where('company_id', $companyId)->orderBy('id')->get(),
        ]);
    }

    public function registerBackupDestination(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'provider_type' => ['required', 'in:'.implode(',', IntegrationBackupMigrationService::VALID_BACKUP_PROVIDERS)],
            'folder_or_bucket' => ['nullable', 'string', 'max:200'],
            'region' => ['nullable', 'string', 'max:64'],
            'endpoint_url' => ['nullable', 'string', 'max:300'],
            'credentials' => ['nullable', 'array'],
            'schedule_cron' => ['nullable', 'string', 'max:32'],
            'retention_count' => ['nullable', 'integer', 'min:1', 'max:365'],
            'is_encrypted' => ['nullable', 'boolean'],
        ]);

        try {
            return response()->json([
                'data' => $int->registerBackupDestination($companyId, $data, $this->actorEmail($request)),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function createMultiCloudBackup(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        $data = $request->validate([
            'destination_ids' => ['nullable', 'array'],
            'destination_ids.*' => ['integer'],
            'format' => ['nullable', 'in:JSON_BUNDLE,SQL_DUMP'],
            'encryption_passphrase' => ['nullable', 'string', 'min:6'],
            'dispatch_remote' => ['nullable', 'boolean'],
        ]);

        try {
            return response()->json([
                'data' => $int->createBackupToDestinations(
                    $companyId,
                    array_map('intval', $data['destination_ids'] ?? []),
                    $data['format'] ?? 'JSON_BUNDLE',
                    $data['encryption_passphrase'] ?? null,
                    (bool) ($data['dispatch_remote'] ?? true),
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function downloadBackup(int $companyId, int $backupId): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $bkp = DatabaseBackup::query()->where('company_id', $companyId)->findOrFail($backupId);
        abort_unless(file_exists($bkp->file_path), 404, 'Backup file not found on disk.');

        return response()->download($bkp->file_path, basename($bkp->file_path));
    }

    public function importTallyXml(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'financial_year_id' => ['required', 'integer'],
            'xml_content' => ['required', 'string'],
            'file_name' => ['nullable', 'string'],
        ]);

        try {
            return response()->json([
                'data' => $int->importTallyXml(
                    $companyId,
                    (int) $data['branch_id'],
                    (int) $data['financial_year_id'],
                    $data['xml_content'],
                    $data['file_name'] ?? null,
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function importPartiesCsv(Request $request, int $companyId, IntegrationBackupMigrationService $int): JsonResponse
    {
        $data = $request->validate([
            'csv_content' => ['required', 'string'],
            'file_name' => ['nullable', 'string'],
        ]);

        try {
            return response()->json([
                'data' => $int->importPartiesCsv($companyId, $data['csv_content'], $data['file_name'] ?? null, $this->actorEmail($request)),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function listDpdpRequests(int $companyId): JsonResponse
    {
        return response()->json([
            'data' => DpdpErasureRequest::query()->where('company_id', $companyId)->orderByDesc('id')->get(),
        ]);
    }

    public function pseudonymizeDpdp(Request $request, int $companyId, DpdpComplianceService $dpdp): JsonResponse
    {
        $data = $request->validate([
            'subject_type' => ['required', 'in:PARTY,EMPLOYEE,USER'],
            'subject_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            return response()->json([
                'data' => $dpdp->pseudonymizeSubject(
                    $companyId,
                    $data['subject_type'],
                    (int) $data['subject_id'],
                    $data['reason'],
                    $this->actorEmail($request),
                ),
            ], 201);
        } catch (AccountingException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function cashFlowDirect(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');

        return response()->json(['data' => $reports->getCashFlowDirect($companyId, $fyId)]);
    }

    public function fundsFlow(Request $request, int $companyId, FinancialReportService $reports): JsonResponse
    {
        $fyId = (int) $request->query('financial_year_id');

        return response()->json(['data' => $reports->getFundsFlowStatement($companyId, $fyId)]);
    }
}
