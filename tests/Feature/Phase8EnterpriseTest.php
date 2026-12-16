<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Services\FinancialReportService;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Governance\Services\IntegrationBackupMigrationService;
use App\Domains\Governance\Services\RbacAndApprovalService;
use App\Domains\Governance\Services\UdfAttachmentPrintService;
use App\Domains\Organization\Services\OrganizationService;
use App\Domains\Parties\Services\CommercialPipelineService;
use App\Domains\Parties\Services\PartyService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase8EnterpriseTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationService $org;

    private LedgerService $ledger;

    private PartyService $parties;

    private CommercialPipelineService $pipeline;

    private RbacAndApprovalService $rbac;

    private UdfAttachmentPrintService $uap;

    private IntegrationBackupMigrationService $int;

    private FinancialReportService $reports;

    private int $companyId;

    private int $branchId;

    private int $fyId;

    /** @var array<string, int> */
    private array $accounts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = app(OrganizationService::class);
        $this->ledger = app(LedgerService::class);
        $this->parties = app(PartyService::class);
        $this->pipeline = app(CommercialPipelineService::class);
        $this->rbac = app(RbacAndApprovalService::class);
        $this->uap = app(UdfAttachmentPrintService::class);
        $this->int = app(IntegrationBackupMigrationService::class);
        $this->reports = app(FinancialReportService::class);

        $boot = $this->org->createCompany(
            code: 'ENTCO',
            name: 'Enterprise Suite India Pvt Ltd',
            stateCode: '27',
            hoGstin: '27AABCE1234E1Z1',
            actor: 'founder',
        );
        $this->companyId = $boot['company']->id;
        $this->branchId = $boot['branch']->id;
        $this->fyId = $boot['financial_year']->id;
        $this->accounts = $boot['accounts'];
    }

    public function test_granular_rbac_and_maker_checker_approval_queue(): void
    {
        $this->rbac->seedStandardRoles($this->companyId);
        $this->rbac->assignUserRole($this->companyId, 'maker_acc', 'ACCOUNTANT', [$this->branchId], ['PAYMENT', 'JOURNAL']);
        $this->rbac->assignUserRole($this->companyId, 'checker_cfo', 'APPROVER');
        $this->rbac->assignUserRole($this->companyId, 'cashier_pos', 'POS_CASHIER');

        $this->assertTrue($this->rbac->checkPermission($this->companyId, 'maker_acc', 'vouchers.create', $this->branchId, 'PAYMENT'));
        $this->assertFalse($this->rbac->checkPermission($this->companyId, 'maker_acc', 'vouchers.approve'));
        $this->assertFalse($this->rbac->checkPermission($this->companyId, 'maker_acc', 'vouchers.create', $this->branchId, 'CONTRA')); // scoped voucher type!
        $this->assertFalse($this->rbac->checkPermission($this->companyId, 'cashier_pos', 'backups.manage'));

        $this->rbac->addApprovalRule($this->companyId, 'VOUCHER', Money::toMinor('50000'), 'APPROVER', true);

        // Submit voucher for approval as maker_acc
        $pending = $this->ledger->createVoucher($this->companyId, $this->branchId, $this->fyId, 'PAYMENT', '2026-04-10', [
            new VoucherLineData($this->accounts['5201'], 'DR', Money::toMinor('75000')),
            new VoucherLineData($this->accounts['1002'], 'CR', Money::toMinor('75000')),
        ], 'High-value office lease', postImmediately: false, submitForApproval: true, actor: 'maker_acc');

        $req = $this->rbac->submitApprovalRequest($this->companyId, 'VOUCHER', $pending->id, Money::toMinor('75000'), 'maker_acc', $this->branchId);

        // Self-approval or cashier approval must be blocked cleanly!
        $selfBlocked = false;
        try {
            $this->rbac->reviewApprovalRequest($this->companyId, $req->id, 'APPROVED', 'maker_acc');
        } catch (AccountingValidationException) {
            $selfBlocked = true;
        }
        $this->assertTrue($selfBlocked);

        // Valid checker approval posts the underlying voucher atomically!
        $approved = $this->rbac->reviewApprovalRequest($this->companyId, $req->id, 'APPROVED', 'checker_cfo', 'Verified lease agreement');
        $this->assertSame('APPROVED', $approved->status);
        $this->assertSame('POSTED', $pending->fresh()->status);

        $diffs = $this->rbac->getAuditLogDiffs($this->companyId);
        $this->assertNotEmpty($diffs);
    }

    public function test_custom_udfs_attachments_and_print_studio_renderer(): void
    {
        $this->uap->defineCustomField($this->companyId, 'COMMERCIAL_DOCUMENT', 'po_ref', 'Buyer PO No', 'TEXT', isRequired: true);
        $this->uap->defineCustomField($this->companyId, 'COMMERCIAL_DOCUMENT', 'priority_tier', 'Priority', 'SELECT', options: ['NORMAL', 'EXPRESS']);

        $buyer = $this->parties->createParty($this->companyId, 'CUSTOMER', 'P-UDF', 'Tata Retail Ltd');
        $inv = $this->pipeline->createDocument($this->companyId, $this->branchId, $this->fyId, $buyer->id, 'TAX_INVOICE', '2026-04-10', [[
            'description' => 'Enterprise AMC',
            'quantity' => 1,
            'unit_price_minor' => Money::toMinor('25000'),
            'gst_rate_bps' => 1800,
        ]], postImmediately: true);

        // Missing required UDF raises validation exception
        $missingBlocked = false;
        try {
            $this->uap->setEntityCustomFields($this->companyId, 'COMMERCIAL_DOCUMENT', $inv->id, ['priority_tier' => 'EXPRESS']);
        } catch (AccountingValidationException) {
            $missingBlocked = true;
        }
        $this->assertTrue($missingBlocked);

        $this->uap->setEntityCustomFields($this->companyId, 'COMMERCIAL_DOCUMENT', $inv->id, [
            'po_ref' => 'TATA-PO-901',
            'priority_tier' => 'EXPRESS',
        ]);

        // Attachment + SHA-256 verification
        $att = $this->uap->storeAttachment($this->companyId, 'COMMERCIAL_DOCUMENT', $inv->id, 'po_scan.pdf', 'application/pdf', '%PDF-1.4 fake binary bytes', 'founder');
        $this->assertTrue($this->uap->verifyAttachmentChecksum($this->companyId, $att->id));
        if (file_exists($att->storage_path)) {
            @unlink($att->storage_path);
        }

        // Visual Print Studio render
        $rendered = $this->uap->renderCommercialDocumentPrint($this->companyId, $inv->id);
        $this->assertStringContainsString('TATA-PO-901', $rendered['html']);
        $this->assertStringContainsString($inv->doc_no, $rendered['html']);
    }

    public function test_hmac_webhooks_checksummed_backups_tally_xml_and_direct_cash_funds_flow(): void
    {
        $ep = $this->int->registerWebhook($this->companyId, 'Ops Hook', 'https://example.invalid/hook', ['voucher.posted'], 'topsecret123');
        $deliveries = $this->int->dispatchWebhookEvent($this->companyId, 'voucher.posted', ['voucher_no' => 'JV/001'], sendHttp: false);
        $this->assertCount(1, $deliveries);
        $rawBody = (string) json_encode($deliveries[0]->payload_json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->assertTrue(\App\Domains\Governance\Services\IntegrationBackupMigrationService::verifyWebhookSignature($rawBody, 'topsecret123', $deliveries[0]->signature_header));

        // TallyPrime XML Import (1 Ledger + 1 Balanced Journal Voucher)
        $tallyXml = <<<XML
<ENVELOPE><BODY><IMPORTDATA><REQUESTDATA>
<TALLYMESSAGE><LEDGER NAME="Travel Conveyance"><PARENT>Indirect Expenses</PARENT></LEDGER></TALLYMESSAGE>
<TALLYMESSAGE><VOUCHER VCHTYPE="PAYMENT">
    <DATE>20260414</DATE>
    <VOUCHERNUMBER>TLY-PAY-77</VOUCHERNUMBER>
    <NARRATION>Migrated from TallyPrime</NARRATION>
    <ALLLEDGERENTRIES.LIST><LEDGERNAME>Travel Conveyance</LEDGERNAME><ISDEEMEDPOSITIVE>Yes</ISDEEMEDPOSITIVE><AMOUNT>-4500.00</AMOUNT></ALLLEDGERENTRIES.LIST>
    <ALLLEDGERENTRIES.LIST><LEDGERNAME>Cash</LEDGERNAME><ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE><AMOUNT>4500.00</AMOUNT></ALLLEDGERENTRIES.LIST>
</VOUCHER></TALLYMESSAGE>
</REQUESTDATA></IMPORTDATA></BODY></ENVELOPE>
XML;
        $job = $this->int->importTallyXml($this->companyId, $this->branchId, $this->fyId, $tallyXml, 'tally_export.xml');
        $this->assertSame(2, $job->created_count);

        // Automated Company Backup + Integrity Check
        $bkp = $this->int->createCompanyBackup($this->companyId, 'founder');
        $verify = $this->int->verifyBackupIntegrity($this->companyId, $bkp->id);
        $this->assertTrue($verify['valid']);
        if (file_exists($bkp->file_path)) {
            @unlink($bkp->file_path);
        }

        // Direct Cash Flow, Funds Flow, and Group Drill-Down reports
        $directCf = $this->reports->getCashFlowDirect($this->companyId, $this->fyId);
        $this->assertSame(Money::toMinor('4500'), $directCf['total_cash_payments_minor']);

        $fundsFlow = $this->reports->getFundsFlowStatement($this->companyId, $this->fyId);
        $this->assertTrue($fundsFlow['reconciles']);

        $drill = $this->reports->getGroupDrillDown($this->companyId, $this->fyId, 'CASH');
        $this->assertCount(1, $drill['accounts']);
    }

    public function test_phase8_http_api_endpoints(): void
    {
        $this->actingAsCompanyMember($this->companyId);

        $this->getJson('/api/v1/openapi.json')
            ->assertOk()
            ->assertJsonPath('openapi', '3.1.0');

        $this->postJson("/api/v1/companies/{$this->companyId}/rbac/seed-roles")->assertCreated();
        $this->postJson("/api/v1/companies/{$this->companyId}/rbac/assign", [
            'actor_identifier' => 'ca_user',
            'role_code' => 'CA_AUDITOR',
        ])->assertCreated();

        $this->postJson("/api/v1/companies/{$this->companyId}/rbac/check", [
            'actor_identifier' => 'ca_user',
            'permission' => 'audit.verify',
        ])->assertOk()->assertJsonPath('data.allowed', true);

        $this->postJson("/api/v1/companies/{$this->companyId}/imports/parties-csv", [
            'csv_content' => "Code,Name,Type,GSTIN,CreditLimit,CreditDays\nCSV-C1,CSV Customer Co,CUSTOMER,,50000,15",
        ])->assertCreated()->assertJsonPath('data.created_count', 1);

        $bkpRes = $this->postJson("/api/v1/companies/{$this->companyId}/backups")->assertCreated();
        $bkpId = (int) $bkpRes->json('data.id');
        $bkpPath = $bkpRes->json('data.file_path');

        $this->postJson("/api/v1/companies/{$this->companyId}/backups/{$bkpId}/verify")
            ->assertOk()
            ->assertJsonPath('data.valid', true);
        if (is_string($bkpPath) && file_exists($bkpPath)) {
            @unlink($bkpPath);
        }

        $this->getJson("/api/v1/companies/{$this->companyId}/audit-diffs")->assertOk();
        $this->getJson("/api/v1/companies/{$this->companyId}/reports/cash-flow-direct?financial_year_id={$this->fyId}")->assertOk();
        $this->getJson("/api/v1/companies/{$this->companyId}/reports/funds-flow?financial_year_id={$this->fyId}")->assertOk();
    }

    public function test_multi_cloud_backup_providers_and_api_endpoints(): void
    {
        $providers = $this->int->getSupportedBackupProviders();
        $codes = array_column($providers, 'code');
        $this->assertContains('GOOGLE_DRIVE', $codes);
        $this->assertContains('ONEDRIVE', $codes);
        $this->assertContains('DROPBOX', $codes);
        $this->assertContains('AWS_S3', $codes);
        $this->assertContains('NEXTCLOUD_WEBDAV', $codes);

        // Register destinations & verify credentials are encrypted at rest
        $gd = $this->int->registerBackupDestination($this->companyId, [
            'name' => 'Corp Google Drive',
            'provider_type' => 'GOOGLE_DRIVE',
            'folder_or_bucket' => 'folder_123abc',
            'credentials' => ['access_token' => 'ya29.fake-gd-token'],
        ], 'founder');
        $this->assertNotEquals('ya29.fake-gd-token', $gd->credentials_encrypted);
        $this->assertStringContainsString('ya29.fake-gd-token', Crypt::decryptString($gd->credentials_encrypted));

        $od = $this->int->registerBackupDestination($this->companyId, [
            'name' => 'Finance OneDrive',
            'provider_type' => 'ONEDRIVE',
            'folder_or_bucket' => 'LedgerCraft/Prod',
            'credentials' => ['access_token' => 'od.fake-token'],
        ]);

        $dbx = $this->int->registerBackupDestination($this->companyId, [
            'name' => 'Audit Dropbox',
            'provider_type' => 'DROPBOX',
            'folder_or_bucket' => '/Backups/ERP',
            'credentials' => ['access_token' => 'sl.fake-dbx-token'],
        ]);

        $s3 = $this->int->registerBackupDestination($this->companyId, [
            'name' => 'AWS S3 Mumbai',
            'provider_type' => 'AWS_S3',
            'folder_or_bucket' => 'apex-erp-vault',
            'region' => 'ap-south-1',
            'credentials' => ['access_key' => 'AKIAFAKEKEY', 'secret_key' => 'fakesecretkey123'],
        ]);

        $dav = $this->int->registerBackupDestination($this->companyId, [
            'name' => 'Nextcloud Vault',
            'provider_type' => 'NEXTCLOUD_WEBDAV',
            'endpoint_url' => 'https://cloud.example.invalid/remote.php/dav/files/erp',
            'folder_or_bucket' => 'Backups',
            'credentials' => ['username' => 'erpbot', 'password' => 'apppass99'],
        ]);

        Http::fake([
            'www.googleapis.com/*' => Http::response(['id' => 'gd_file_991'], 200),
            'graph.microsoft.com/*' => Http::response(['id' => 'od_item_882', 'webUrl' => 'https://1drv.ms/u/od_item_882'], 201),
            'content.dropboxapi.com/*' => Http::response(['id' => 'id:dbx_773', 'path_display' => '/Backups/ERP/bkp.sql.enc'], 200),
            '*.s3.ap-south-1.amazonaws.com/*' => Http::response('', 200, ['ETag' => '"s3-etag-445"']),
            'cloud.example.invalid/*' => Http::response('', 201),
        ]);

        $multi = $this->int->createBackupToDestinations(
            $this->companyId,
            [$gd->id, $od->id, $dbx->id, $s3->id, $dav->id],
            format: 'SQL_DUMP',
            encryptionPassphrase: 'StrongVaultPassword#2026',
            dispatchRemote: true,
            actor: 'founder',
        );

        $this->assertSame('SQL_DUMP', $multi['format']);
        $this->assertTrue($multi['is_encrypted']);
        $this->assertCount(5, $multi['backups']);
        foreach ($multi['backups'] as $row) {
            $this->assertSame('SYNCED', $row->sync_status);
        }

        // Verify AES-256 decryption reconstructs valid MySQL INSERT statements
        $decryptedSql = $this->int->decryptBackupPayload($this->companyId, $multi['backups'][0]->id, 'StrongVaultPassword#2026');
        $this->assertStringContainsString('INSERT INTO `companies`', $decryptedSql);

        // Verify exact cloud protocol headers fired
        Http::assertSent(fn ($req) => str_contains($req->url(), 'content.dropboxapi.com') && $req->hasHeader('Dropbox-API-Arg'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 's3.ap-south-1.amazonaws.com') && str_starts_with($req->header('Authorization')[0] ?? '', 'AWS4-HMAC-SHA256'));

        // Verify REST endpoints for providers, destinations, multi-backup & download
        $this->actingAsCompanyMember($this->companyId);
        $this->getJson("/api/v1/companies/{$this->companyId}/backup-providers")->assertOk();
        $this->getJson("/api/v1/companies/{$this->companyId}/backup-destinations")->assertOk()->assertJsonCount(5, 'data');
        $dl = $this->get("/api/v1/companies/{$this->companyId}/backups/{$multi['backups'][0]->id}/download");
        $dl->assertOk();

        $filePath = $multi['backups'][0]->file_path;
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }
}
