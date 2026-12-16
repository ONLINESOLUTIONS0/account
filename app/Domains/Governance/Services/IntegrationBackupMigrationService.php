<?php

declare(strict_types=1);

namespace App\Domains\Governance\Services;

use App\Domains\Accounting\DTOs\VoucherLineData;
use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Accounting\Models\Account;
use App\Domains\Accounting\Models\AccountGroup;
use App\Domains\Accounting\Services\LedgerService;
use App\Domains\Governance\Models\BackupDestination;
use App\Domains\Governance\Models\DatabaseBackup;
use App\Domains\Governance\Models\DataImportJob;
use App\Domains\Governance\Models\WebhookDelivery;
use App\Domains\Governance\Models\WebhookEndpoint;
use App\Domains\Parties\Services\PartyService;
use App\Support\Money;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use SimpleXMLElement;

/**
 * Handles HMAC-SHA256 Signed Webhooks, Checksummed Company MySQL Snapshot Backups,
 * TallyPrime XML & CSV Data Importers, and Live OpenAPI 3.1 Specification Generation.
 */
final class IntegrationBackupMigrationService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PartyService $parties,
        private readonly AuditLogService $auditLog,
    ) {}

    public function registerWebhook(
        int $companyId,
        string $name,
        string $targetUrl,
        array $events,
        ?string $secretKey = null,
    ): WebhookEndpoint {
        return WebhookEndpoint::query()->create([
            'company_id' => $companyId,
            'name' => trim($name),
            'target_url' => trim($targetUrl),
            'secret_key' => $secretKey ?: 'whsec_'.bin2hex(random_bytes(16)),
            'events_json' => array_values($events),
            'is_active' => true,
        ]);
    }

    /**
     * Sign & dispatch (or queue) an HMAC-SHA256 webhook event to all matching company endpoints.
     *
     * @return list<WebhookDelivery>
     */
    public function dispatchWebhookEvent(
        int $companyId,
        string $eventName,
        array $payload,
        bool $sendHttp = false,
    ): array {
        $endpoints = WebhookEndpoint::query()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->get();

        $deliveries = [];
        foreach ($endpoints as $ep) {
            $subscribed = $ep->events_json ?? [];
            if (! in_array('*', $subscribed, true) && ! in_array($eventName, $subscribed, true)) {
                continue;
            }

            $envelope = [
                'event' => $eventName,
                'company_id' => $companyId,
                'timestamp' => now('UTC')->toIso8601String(),
                'data' => $payload,
            ];
            $json = (string) json_encode($envelope, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $sigHeader = 'sha256='.hash_hmac('sha256', $json, $ep->secret_key);

            $status = 'PENDING';
            $httpStatus = null;
            $respBody = null;
            $deliveredAt = null;

            if ($sendHttp) {
                try {
                    $resp = Http::timeout(5)
                        ->withHeaders([
                            'Content-Type' => 'application/json',
                            'X-LedgerCraft-Event' => $eventName,
                            'X-LedgerCraft-Signature' => $sigHeader,
                        ])
                        ->withBody($json, 'application/json')
                        ->post($ep->target_url);
                    $httpStatus = $resp->status();
                    $respBody = mb_substr($resp->body(), 0, 1000);
                    $status = $resp->successful() ? 'DELIVERED' : 'FAILED';
                    $deliveredAt = $resp->successful() ? now() : null;
                } catch (\Throwable $e) {
                    $status = 'FAILED';
                    $respBody = mb_substr($e->getMessage(), 0, 500);
                }
            }

            $deliveries[] = WebhookDelivery::query()->create([
                'company_id' => $companyId,
                'endpoint_id' => $ep->id,
                'event_name' => $eventName,
                'payload_json' => $envelope,
                'signature_header' => $sigHeader,
                'attempt_count' => 1,
                'http_status' => $httpStatus,
                'status' => $status,
                'response_body' => $respBody,
                'delivered_at' => $deliveredAt,
            ]);
        }

        return $deliveries;
    }

    public static function verifyWebhookSignature(string $rawBody, string $secretKey, string $signatureHeader): bool
    {
        $expected = 'sha256='.hash_hmac('sha256', $rawBody, $secretKey);

        return hash_equals($expected, trim($signatureHeader));
    }

    public const VALID_BACKUP_PROVIDERS = [
        'LOCAL',
        'GOOGLE_DRIVE',
        'ONEDRIVE',
        'DROPBOX',
        'AWS_S3',
        'NEXTCLOUD_WEBDAV',
        'SFTP_CUSTOM',
    ];

    /**
     * Catalog of all supported Local & Cloud Backup providers (Google Drive, OneDrive, Dropbox, S3/R2, WebDAV, SFTP).
     *
     * @return list<array<string, mixed>>
     */
    public function getSupportedBackupProviders(): array
    {
        return [
            ['code' => 'LOCAL', 'name' => 'Local Server Vault', 'auth_fields' => [], 'description' => 'SHA-256 checksummed on-disk backup vault'],
            ['code' => 'GOOGLE_DRIVE', 'name' => 'Google Drive', 'auth_fields' => ['access_token'], 'description' => 'Upload backups via Google Drive API v3 into a target Folder ID'],
            ['code' => 'ONEDRIVE', 'name' => 'Microsoft OneDrive', 'auth_fields' => ['access_token'], 'description' => 'Upload backups via Microsoft Graph OneDrive API'],
            ['code' => 'DROPBOX', 'name' => 'Dropbox', 'auth_fields' => ['access_token'], 'description' => 'Upload backups via Dropbox Content API v2'],
            ['code' => 'AWS_S3', 'name' => 'Amazon S3 / Cloudflare R2 / MinIO', 'auth_fields' => ['access_key', 'secret_key'], 'description' => 'SigV4-signed S3 object storage uploads'],
            ['code' => 'NEXTCLOUD_WEBDAV', 'name' => 'Nextcloud / OwnCloud / WebDAV', 'auth_fields' => ['username', 'password'], 'description' => 'Direct HTTP PUT backup push over WebDAV'],
            ['code' => 'SFTP_CUSTOM', 'name' => 'SFTP / Custom Remote Storage', 'auth_fields' => ['access_token'], 'description' => 'Push encrypted archive to custom storage gateway endpoint'],
        ];
    }

    /**
     * @return list<BackupDestination>
     */
    public function seedDefaultBackupDestinations(int $companyId): array
    {
        $defaults = [
            ['name' => 'Local Server Vault', 'provider_type' => 'LOCAL', 'folder_or_bucket' => 'storage/app/private/backups', 'schedule_cron' => 'DAILY_0200'],
            ['name' => 'Google Drive Cloud Backup', 'provider_type' => 'GOOGLE_DRIVE', 'folder_or_bucket' => 'LedgerCraft_Backups', 'schedule_cron' => 'DAILY_0230'],
            ['name' => 'Microsoft OneDrive Backup', 'provider_type' => 'ONEDRIVE', 'folder_or_bucket' => '/Apps/LedgerCraft/Backups', 'schedule_cron' => 'DAILY_0300'],
            ['name' => 'Dropbox Cloud Vault', 'provider_type' => 'DROPBOX', 'folder_or_bucket' => '/LedgerCraft/Backups', 'schedule_cron' => 'WEEKLY_SUN'],
        ];

        $out = [];
        foreach ($defaults as $row) {
            $out[] = BackupDestination::query()->firstOrCreate(
                ['company_id' => $companyId, 'name' => $row['name']],
                [
                    'provider_type' => $row['provider_type'],
                    'folder_or_bucket' => $row['folder_or_bucket'],
                    'schedule_cron' => $row['schedule_cron'],
                    'retention_count' => 14,
                    'is_encrypted' => true,
                    'is_active' => true,
                ]
            );
        }

        return $out;
    }

    public function registerBackupDestination(
        int $companyId,
        array $data,
        string $actor = 'system',
    ): BackupDestination {
        $provider = strtoupper(trim((string) ($data['provider_type'] ?? '')));
        if (! in_array($provider, self::VALID_BACKUP_PROVIDERS, true)) {
            throw new AccountingValidationException("Unsupported backup provider_type: {$provider}");
        }

        $credsEncrypted = null;
        if (! empty($data['credentials']) && is_array($data['credentials'])) {
            $credsEncrypted = Crypt::encryptString((string) json_encode($data['credentials']));
        }

        $dest = BackupDestination::query()->updateOrCreate(
            ['company_id' => $companyId, 'name' => trim((string) $data['name'])],
            [
                'provider_type' => $provider,
                'folder_or_bucket' => isset($data['folder_or_bucket']) ? trim((string) $data['folder_or_bucket']) : null,
                'region' => isset($data['region']) ? trim((string) $data['region']) : null,
                'endpoint_url' => isset($data['endpoint_url']) ? trim((string) $data['endpoint_url']) : null,
                'credentials_encrypted' => $credsEncrypted,
                'schedule_cron' => strtoupper(trim((string) ($data['schedule_cron'] ?? 'DAILY_0200'))),
                'retention_count' => max(1, (int) ($data['retention_count'] ?? 14)),
                'is_encrypted' => (bool) ($data['is_encrypted'] ?? true),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]
        );

        $this->auditLog->append($companyId, 'BACKUP_DESTINATION', $dest->id, 'CONFIGURE', $actor, after: [
            'name' => $dest->name,
            'provider_type' => $dest->provider_type,
            'folder_or_bucket' => $dest->folder_or_bucket,
        ]);

        return $dest;
    }

    /**
     * Transactionally consistent pure-PHP MySQL company backup snapshot with SHA-256 integrity sealing.
     */
    public function createCompanyBackup(int $companyId, string $actor = 'system'): DatabaseBackup
    {
        $result = $this->createBackupToDestinations($companyId, [], 'JSON_BUNDLE', null, false, $actor);

        return $result['backups'][0];
    }

    /**
     * Export company MySQL data once and fan out simultaneously across multiple Local & Cloud Destinations
     * (Google Drive, OneDrive, Dropbox, S3/R2, WebDAV, SFTP, Local).
     *
     * @param list<int> $destinationIds
     * @return array<string, mixed>
     */
    public function createBackupToDestinations(
        int $companyId,
        array $destinationIds = [],
        string $format = 'JSON_BUNDLE',
        ?string $encryptionPassphrase = null,
        bool $dispatchRemote = true,
        string $actor = 'system',
    ): array {
        $fmt = strtoupper(trim($format));
        if (! in_array($fmt, ['JSON_BUNDLE', 'SQL_DUMP'], true)) {
            throw new AccountingValidationException("Unsupported backup format: {$format}");
        }

        [$snapshot, $counts] = $this->captureCompanySnapshot($companyId);

        $dir = storage_path("app/private/backups/{$companyId}");
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $baseNo = 'BKP-'.$companyId.'-'.date('YmdHis').'-'.strtoupper(bin2hex(random_bytes(2)));
        $rawContent = $fmt === 'SQL_DUMP'
            ? $this->buildSqlDumpPayload($baseNo, $companyId, $snapshot)
            : (string) json_encode([
                'backup_no' => $baseNo,
                'company_id' => $companyId,
                'generated_at' => now('UTC')->toIso8601String(),
                'table_counts' => $counts,
                'data' => $snapshot,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        $encrypted = $encryptionPassphrase !== null && $encryptionPassphrase !== '';
        $finalBytes = $encrypted ? $this->encryptPayload($rawContent, $encryptionPassphrase) : $rawContent;
        $ext = ($fmt === 'SQL_DUMP' ? 'sql' : 'json').($encrypted ? '.enc' : '');
        $fileName = "{$baseNo}.{$ext}";
        $fullPath = $dir.DIRECTORY_SEPARATOR.$fileName;
        file_put_contents($fullPath, $finalBytes);

        $checksum = hash('sha256', $finalBytes);
        $size = strlen($finalBytes);

        $destinations = $destinationIds !== []
            ? BackupDestination::query()->where('company_id', $companyId)->whereIn('id', $destinationIds)->where('is_active', true)->get()
            : collect();

        $createdBackups = [];
        if ($destinations->isEmpty()) {
            $createdBackups[] = $this->recordBackupRow($companyId, null, 'LOCAL', $baseNo, $fmt, $fullPath, $size, $checksum, $encrypted, $counts, 'COMPLETED', 'LOCAL_ONLY', null, null, null, $actor);
        } else {
            foreach ($destinations as $idx => $dest) {
                $rowNo = $idx === 0 ? $baseNo : "{$baseNo}-{$dest->provider_type}";
                $remoteId = null;
                $remoteUrl = null;
                $syncStatus = $dest->provider_type === 'LOCAL' ? 'LOCAL_ONLY' : 'PENDING_UPLOAD';
                $syncError = null;
                $status = 'COMPLETED';

                if ($dest->provider_type !== 'LOCAL' && $dispatchRemote) {
                    $creds = $this->decryptDestinationCreds($dest);
                    if ($creds !== []) {
                        try {
                            $upload = $this->pushToCloudProvider($dest, $creds, $fileName, $finalBytes);
                            $remoteId = $upload['remote_file_id'];
                            $remoteUrl = $upload['remote_url'];
                            $syncStatus = 'SYNCED';
                            $dest->last_synced_at = now();
                            $dest->save();
                        } catch (\Throwable $e) {
                            $syncStatus = 'FAILED';
                            $syncError = mb_substr($e->getMessage(), 0, 500);
                        }
                    }
                }

                $createdBackups[] = $this->recordBackupRow($companyId, $dest->id, $dest->provider_type, $rowNo, $fmt, $fullPath, $size, $checksum, $encrypted, $counts, $status, $syncStatus, $remoteId, $remoteUrl, $syncError, $actor);
            }
        }

        $this->auditLog->append($companyId, 'DATABASE_BACKUP', $createdBackups[0]->id, 'MULTI_BACKUP', $actor, after: [
            'backup_no' => $baseNo,
            'format' => $fmt,
            'destinations' => array_map(fn ($b) => ['provider' => $b->provider_type, 'sync_status' => $b->sync_status], $createdBackups),
        ]);

        return [
            'backup_no' => $baseNo,
            'format' => $fmt,
            'is_encrypted' => $encrypted,
            'sha256_checksum' => $checksum,
            'size_bytes' => $size,
            'backups' => $createdBackups,
        ];
    }

    public function decryptBackupPayload(int $companyId, int $backupId, string $passphrase): string
    {
        $bkp = DatabaseBackup::query()->where('company_id', $companyId)->findOrFail($backupId);
        if (! file_exists($bkp->file_path)) {
            throw new AccountingValidationException("Backup file missing for {$bkp->backup_no}.");
        }
        $bytes = (string) file_get_contents($bkp->file_path);
        if (! $bkp->is_encrypted) {
            return $bytes;
        }

        $decoded = json_decode($bytes, true);
        if (! is_array($decoded) || ! isset($decoded['iv'], $decoded['ciphertext'])) {
            throw new AccountingValidationException('Malformed encrypted backup container.');
        }

        $key = hash('sha256', $passphrase, true);
        $plain = openssl_decrypt(base64_decode((string) $decoded['ciphertext']), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, base64_decode((string) $decoded['iv']));
        if ($plain === false) {
            throw new AccountingValidationException('Invalid backup encryption passphrase.');
        }

        return $plain;
    }

    /**
     * @return array{0: array<string, list<array<string, mixed>>>, 1: array<string, int>}
     */
    private function captureCompanySnapshot(int $companyId): array
    {
        $tables = [
            'companies' => 'id',
            'branches' => 'company_id',
            'financial_years' => 'company_id',
            'account_groups' => 'company_id',
            'accounts' => 'company_id',
            'vouchers' => 'company_id',
            'ledger_entries' => 'company_id',
            'parties' => 'company_id',
            'commercial_documents' => 'company_id',
            'items' => 'company_id',
            'bank_accounts' => 'company_id',
            'fixed_assets' => 'company_id',
            'employees' => 'company_id',
            'audit_logs' => 'company_id',
        ];

        $snapshot = [];
        $counts = [];
        DB::transaction(function () use ($companyId, $tables, &$snapshot, &$counts): void {
            foreach ($tables as $tbl => $col) {
                $rows = DB::table($tbl)->where($col, $companyId)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
                $snapshot[$tbl] = $rows;
                $counts[$tbl] = count($rows);
            }
        });

        return [$snapshot, $counts];
    }

    private function buildSqlDumpPayload(string $backupNo, int $companyId, array $snapshot): string
    {
        $lines = [
            "-- LedgerCraft MySQL Company Snapshot ({$backupNo}, company_id={$companyId})",
            '-- Generated UTC: '.now('UTC')->toIso8601String(),
            'SET FOREIGN_KEY_CHECKS=0;',
        ];
        foreach ($snapshot as $table => $rows) {
            $lines[] = "-- Table: {$table} (".count($rows).' rows)';
            foreach ($rows as $row) {
                $cols = implode('`, `', array_keys($row));
                $vals = array_map(function ($v) {
                    if ($v === null) {
                        return 'NULL';
                    }
                    if (is_bool($v)) {
                        return $v ? '1' : '0';
                    }
                    if (is_int($v) || is_float($v)) {
                        return (string) $v;
                    }

                    return "'".str_replace(["\\", "'", "\r", "\n"], ["\\\\", "''", "\\r", "\\n"], (string) $v)."'";
                }, array_values($row));
                $lines[] = "INSERT INTO `{$table}` (`{$cols}`) VALUES (".implode(', ', $vals).');';
            }
        }
        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';

        return implode("\n", $lines)."\n";
    }

    private function encryptPayload(string $rawContent, string $passphrase): string
    {
        $key = hash('sha256', $passphrase, true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($rawContent, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new AccountingValidationException('Failed to encrypt backup payload.');
        }

        return (string) json_encode([
            'cipher' => 'AES-256-CBC',
            'iv' => base64_encode($iv),
            'ciphertext' => base64_encode($cipher),
        ], JSON_PRETTY_PRINT);
    }

    /**
     * @return array<string, mixed>
     */
    private function decryptDestinationCreds(BackupDestination $dest): array
    {
        if (! $dest->credentials_encrypted) {
            return [];
        }
        $json = Crypt::decryptString($dest->credentials_encrypted);
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{remote_file_id: string, remote_url: string|null}
     */
    private function pushToCloudProvider(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        return match ($dest->provider_type) {
            'GOOGLE_DRIVE' => $this->uploadToGoogleDrive($dest, $creds, $fileName, $bytes),
            'ONEDRIVE' => $this->uploadToOneDrive($dest, $creds, $fileName, $bytes),
            'DROPBOX' => $this->uploadToDropbox($dest, $creds, $fileName, $bytes),
            'AWS_S3' => $this->uploadToS3SigV4($dest, $creds, $fileName, $bytes),
            'NEXTCLOUD_WEBDAV' => $this->uploadToWebDav($dest, $creds, $fileName, $bytes),
            'SFTP_CUSTOM' => $this->uploadToCustomGateway($dest, $creds, $fileName, $bytes),
            default => ['remote_file_id' => $fileName, 'remote_url' => null],
        };
    }

    private function uploadToGoogleDrive(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        $token = (string) ($creds['access_token'] ?? throw new AccountingValidationException('Google Drive access_token missing.'));
        $boundary = 'lc_gd_'.bin2hex(random_bytes(8));
        $meta = ['name' => $fileName];
        if (! empty($dest->folder_or_bucket)) {
            $meta['parents'] = [$dest->folder_or_bucket];
        }

        $body = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n"
            .json_encode($meta)."\r\n"
            ."--{$boundary}\r\nContent-Type: application/octet-stream\r\n\r\n"
            .$bytes."\r\n--{$boundary}--";

        $resp = Http::withToken($token)
            ->withBody($body, "multipart/related; boundary={$boundary}")
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart')
            ->throw();

        $id = (string) ($resp->json('id') ?? $fileName);

        return ['remote_file_id' => $id, 'remote_url' => "https://drive.google.com/file/d/{$id}/view"];
    }

    private function uploadToOneDrive(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        $token = (string) ($creds['access_token'] ?? throw new AccountingValidationException('OneDrive access_token missing.'));
        $folder = trim((string) ($dest->folder_or_bucket ?: 'LedgerCraftBackups'), '/');
        $url = "https://graph.microsoft.com/v1.0/me/drive/root:/{$folder}/{$fileName}:/content";

        $resp = Http::withToken($token)
            ->withBody($bytes, 'application/octet-stream')
            ->put($url)
            ->throw();

        return [
            'remote_file_id' => (string) ($resp->json('id') ?? $fileName),
            'remote_url' => $resp->json('webUrl'),
        ];
    }

    private function uploadToDropbox(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        $token = (string) ($creds['access_token'] ?? throw new AccountingValidationException('Dropbox access_token missing.'));
        $folder = '/'.trim((string) ($dest->folder_or_bucket ?: 'LedgerCraftBackups'), '/');
        $path = "{$folder}/{$fileName}";

        $resp = Http::withToken($token)
            ->withHeaders([
                'Dropbox-API-Arg' => (string) json_encode(['path' => $path, 'mode' => 'overwrite', 'autorename' => true]),
            ])
            ->withBody($bytes, 'application/octet-stream')
            ->post('https://content.dropboxapi.com/2/files/upload')
            ->throw();

        return [
            'remote_file_id' => (string) ($resp->json('id') ?? $path),
            'remote_url' => (string) ($resp->json('path_display') ?? $path),
        ];
    }

    private function uploadToS3SigV4(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        $accessKey = (string) ($creds['access_key'] ?? throw new AccountingValidationException('S3 access_key missing.'));
        $secretKey = (string) ($creds['secret_key'] ?? throw new AccountingValidationException('S3 secret_key missing.'));
        $bucket = trim((string) ($dest->folder_or_bucket ?: 'ledgercraft-backups'), '/');
        $region = trim((string) ($dest->region ?: 'ap-south-1'));
        $baseEndpoint = $dest->endpoint_url
            ? rtrim($dest->endpoint_url, '/')."/{$bucket}"
            : "https://{$bucket}.s3.{$region}.amazonaws.com";

        $objectKey = "company-{$dest->company_id}/{$fileName}";
        $fullUrl = "{$baseEndpoint}/{$objectKey}";
        $parsed = parse_url($fullUrl);
        $host = $parsed['host'];
        $uri = $parsed['path'] ?? '/';

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = hash('sha256', $bytes);

        $canonicalHeaders = "host:{$host}\nx-amz-content-sha256:{$payloadHash}\nx-amz-date:{$amzDate}\n";
        $signedHeaders = 'host;x-amz-content-sha256;x-amz-date';
        $canonicalReq = "PUT\n{$uri}\n\n{$canonicalHeaders}\n{$signedHeaders}\n{$payloadHash}";
        $scope = "{$dateStamp}/{$region}/s3/aws4_request";
        $stringToSign = "AWS4-HMAC-SHA256\n{$amzDate}\n{$scope}\n".hash('sha256', $canonicalReq);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4'.$secretKey, true);
        $kRegion = hash_hmac('sha256', $region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $sig = hash_hmac('sha256', $stringToSign, $kSigning);
        $authHeader = "AWS4-HMAC-SHA256 Credential={$accessKey}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$sig}";

        $resp = Http::withHeaders([
            'Authorization' => $authHeader,
            'x-amz-content-sha256' => $payloadHash,
            'x-amz-date' => $amzDate,
        ])->withBody($bytes, 'application/octet-stream')->put($fullUrl)->throw();

        return [
            'remote_file_id' => trim((string) ($resp->header('ETag') ?: $objectKey), '"'),
            'remote_url' => $fullUrl,
        ];
    }

    private function uploadToWebDav(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        $base = rtrim((string) ($dest->endpoint_url ?? throw new AccountingValidationException('WebDAV endpoint_url missing.')), '/');
        $folder = trim((string) ($dest->folder_or_bucket ?? ''), '/');
        $url = $folder !== '' ? "{$base}/{$folder}/{$fileName}" : "{$base}/{$fileName}";

        $req = Http::withBody($bytes, 'application/octet-stream');
        if (! empty($creds['username'])) {
            $req = $req->withBasicAuth((string) $creds['username'], (string) ($creds['password'] ?? ''));
        } elseif (! empty($creds['access_token'])) {
            $req = $req->withToken((string) $creds['access_token']);
        }
        $req->put($url)->throw();

        return ['remote_file_id' => $fileName, 'remote_url' => $url];
    }

    private function uploadToCustomGateway(BackupDestination $dest, array $creds, string $fileName, string $bytes): array
    {
        $url = (string) ($dest->endpoint_url ?? throw new AccountingValidationException('Custom remote endpoint_url missing.'));
        $req = Http::withHeaders(['X-Backup-Filename' => $fileName])->withBody($bytes, 'application/octet-stream');
        if (! empty($creds['access_token'])) {
            $req = $req->withToken((string) $creds['access_token']);
        }
        $resp = $req->post($url)->throw();

        return ['remote_file_id' => (string) ($resp->json('id') ?? $fileName), 'remote_url' => $url];
    }

    private function recordBackupRow(
        int $companyId,
        ?int $destinationId,
        string $providerType,
        string $backupNo,
        string $format,
        string $fullPath,
        int $size,
        string $checksum,
        bool $encrypted,
        array $counts,
        string $status,
        string $syncStatus,
        ?string $remoteId,
        ?string $remoteUrl,
        ?string $syncError,
        string $actor,
    ): DatabaseBackup {
        return DatabaseBackup::query()->create([
            'company_id' => $companyId,
            'destination_id' => $destinationId,
            'provider_type' => $providerType,
            'backup_no' => $backupNo,
            'format' => $format,
            'file_path' => $fullPath,
            'remote_file_id' => $remoteId,
            'remote_url' => $remoteUrl,
            'size_bytes' => $size,
            'sha256_checksum' => $checksum,
            'is_encrypted' => $encrypted,
            'table_counts_json' => $counts,
            'status' => $status,
            'sync_status' => $syncStatus,
            'sync_error' => $syncError,
            'created_by' => $actor,
        ]);
    }

    public function verifyBackupIntegrity(int $companyId, int $backupId): array
    {
        $bkp = DatabaseBackup::query()->where('company_id', $companyId)->findOrFail($backupId);
        if (! file_exists($bkp->file_path)) {
            $bkp->status = 'FAILED';
            $bkp->save();

            return ['valid' => false, 'reason' => 'Backup file missing from storage.'];
        }

        $actual = hash_file('sha256', $bkp->file_path);
        $ok = hash_equals($bkp->sha256_checksum, (string) $actual);
        $bkp->status = $ok ? 'VERIFIED' : 'FAILED';
        $bkp->save();

        return ['valid' => $ok, 'backup_no' => $bkp->backup_no, 'sha256_checksum' => $actual];
    }

    /**
     * TallyPrime XML Importer: ingests <LEDGER> masters and <VOUCHER> transactions inside <TALLYMESSAGE>.
     */
    public function importTallyXml(
        int $companyId,
        int $branchId,
        int $financialYearId,
        string $xmlContent,
        ?string $fileName = null,
        string $actor = 'system',
    ): DataImportJob {
        $xml = @simplexml_load_string($xmlContent);
        if (! $xml instanceof SimpleXMLElement) {
            throw new AccountingValidationException('Invalid Tally XML payload.');
        }

        return DB::transaction(function () use ($companyId, $branchId, $financialYearId, $xml, $fileName, $actor): DataImportJob {
            $created = 0;
            $skipped = 0;
            $vouchersImported = 0;
            $ledgersImported = 0;

            $messages = $xml->xpath('//TALLYMESSAGE') ?: [];
            foreach ($messages as $msg) {
                if (isset($msg->LEDGER)) {
                    $name = trim((string) ($msg->LEDGER['NAME'] ?? $msg->LEDGER->NAME ?? ''));
                    if ($name === '') {
                        $skipped++;
                        continue;
                    }
                    $parentName = trim((string) ($msg->LEDGER->PARENT ?? 'Indirect Expenses'));
                    $group = AccountGroup::query()
                        ->where('company_id', $companyId)
                        ->whereRaw('LOWER(name) = ?', [strtolower($parentName)])
                        ->first()
                        ?? AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_EXP')->firstOrFail();

                    $existing = Account::query()->where('company_id', $companyId)->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
                    if ($existing) {
                        $skipped++;
                    } else {
                        $code = 'TLY-'.strtoupper(substr(preg_replace('/[^A-Z0-9]/i', '', $name) ?: 'LED', 0, 8)).'-'.($ledgersImported + 1);
                        $this->ledger->createAccount($companyId, $group->id, $code, $name, actor: $actor);
                        $created++;
                        $ledgersImported++;
                    }
                }

                if (isset($msg->VOUCHER)) {
                    $vNode = $msg->VOUCHER;
                    $vTypeRaw = strtoupper(trim((string) ($vNode['VCHTYPE'] ?? $vNode->VOUCHERTYPENAME ?? 'JOURNAL')));
                    $vType = in_array($vTypeRaw, LedgerService::VALID_VOUCHER_TYPES, true) ? $vTypeRaw : 'JOURNAL';
                    $rawDate = preg_replace('/\D/', '', (string) ($vNode->DATE ?? date('Ymd'))) ?: date('Ymd');
                    $vDate = substr($rawDate, 0, 4).'-'.substr($rawDate, 4, 2).'-'.substr($rawDate, 6, 2);
                    $narration = trim((string) ($vNode->NARRATION ?? 'Imported from Tally XML'));
                    $ref = trim((string) ($vNode->VOUCHERNUMBER ?? '')) ?: null;

                    $entries = $vNode->xpath('./ALLLEDGERENTRIES.LIST | ./LEDGERENTRIES.LIST') ?: [];
                    $lines = [];
                    foreach ($entries as $entry) {
                        $ledgerName = trim((string) ($entry->LEDGERNAME ?? ''));
                        $rawAmtStr = trim((string) ($entry->AMOUNT ?? '0'));
                        $isDeemedPositive = strtoupper(trim((string) ($entry->ISDEEMEDPOSITIVE ?? ''))) === 'YES';

                        $signedMinor = Money::toMinor($rawAmtStr);
                        if ($signedMinor === 0) {
                            continue;
                        }

                        // Tally convention: negative AMOUNT or ISDEEMEDPOSITIVE=Yes denotes Debit (DR), positive denotes Credit (CR)
                        $side = ($isDeemedPositive || $signedMinor < 0) ? 'DR' : 'CR';
                        $acc = Account::query()->where('company_id', $companyId)->whereRaw('LOWER(name) = ?', [strtolower($ledgerName)])->first();
                        if (! $acc) {
                            $fallbackGroup = AccountGroup::query()->where('company_id', $companyId)->where('code', 'INDIRECT_EXP')->firstOrFail();
                            $code = 'TLY-'.strtoupper(substr(preg_replace('/[^A-Z0-9]/i', '', $ledgerName) ?: 'AC', 0, 8)).'-'.random_int(10, 99);
                            $acc = $this->ledger->createAccount($companyId, $fallbackGroup->id, $code, $ledgerName, actor: $actor);
                            $created++;
                            $ledgersImported++;
                        }

                        $lines[] = new VoucherLineData($acc->id, $side, abs($signedMinor), lineNarration: $narration);
                    }

                    if (count($lines) >= 2) {
                        $this->ledger->createVoucher($companyId, $branchId, $financialYearId, $vType, $vDate, $lines, $narration, $ref, postImmediately: true, actor: $actor);
                        $created++;
                        $vouchersImported++;
                    }
                }
            }

            return DataImportJob::query()->create([
                'company_id' => $companyId,
                'source_type' => 'TALLY_XML',
                'file_name' => $fileName ?? 'tally_import.xml',
                'created_count' => $created,
                'updated_count' => 0,
                'skipped_count' => $skipped,
                'summary_json' => [
                    'ledgers_imported' => $ledgersImported,
                    'vouchers_imported' => $vouchersImported,
                ],
                'imported_by' => $actor,
            ]);
        });
    }

    public function importPartiesCsv(
        int $companyId,
        string $csvContent,
        ?string $fileName = null,
        string $actor = 'system',
    ): DataImportJob {
        $lines = preg_split("/\r\n|\n|\r/", ltrim($csvContent, "\xEF\xBB\xBF")) ?: [];
        $rows = array_values(array_filter(array_map('str_getcsv', $lines), fn ($r) => count($r) >= 2 && trim((string) $r[0]) !== ''));
        if (count($rows) < 2) {
            throw new AccountingValidationException('Parties CSV must include header + at least 1 row.');
        }

        return DB::transaction(function () use ($companyId, $rows, $fileName, $actor): DataImportJob {
            $created = 0;
            $skipped = 0;
            foreach (array_slice($rows, 1) as $row) {
                $code = strtoupper(trim((string) ($row[0] ?? '')));
                $name = trim((string) ($row[1] ?? ''));
                $type = strtoupper(trim((string) ($row[2] ?? 'CUSTOMER')));
                $gstin = trim((string) ($row[3] ?? '')) ?: null;
                $creditLimitStr = trim((string) ($row[4] ?? '0')) ?: '0';
                $creditDays = (int) ($row[5] ?? 30);

                if ($code === '' || $name === '') {
                    $skipped++;
                    continue;
                }

                $exists = DB::table('parties')->where('company_id', $companyId)->where('code', $code)->exists();
                if ($exists) {
                    $skipped++;
                    continue;
                }

                $this->parties->createParty(
                    $companyId,
                    in_array($type, ['CUSTOMER', 'VENDOR', 'BOTH'], true) ? $type : 'CUSTOMER',
                    $code,
                    $name,
                    gstin: $gstin,
                    creditLimitMinor: Money::toMinor($creditLimitStr),
                    creditDays: $creditDays,
                    actor: $actor,
                );
                $created++;
            }

            return DataImportJob::query()->create([
                'company_id' => $companyId,
                'source_type' => 'PARTIES_CSV',
                'file_name' => $fileName ?? 'parties.csv',
                'created_count' => $created,
                'updated_count' => 0,
                'skipped_count' => $skipped,
                'imported_by' => $actor,
            ]);
        });
    }

    /**
     * Dynamically builds OpenAPI 3.1.0 specification from live Laravel /api/v1 routes.
     */
    public function generateOpenApiSpec(): array
    {
        $paths = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }
            $openPath = '/'.substr($uri, 4); // strip leading 'api/' since server base or full '/api/v1/...'
            $methods = array_diff($route->methods(), ['HEAD']);
            foreach ($methods as $method) {
                $m = strtolower($method);
                $paths['/api'.$openPath][$m] = [
                    'summary' => $route->getActionMethod(),
                    'operationId' => str_replace(['/', '{', '}', '-'], '_', trim($uri, '/').'_'.$m),
                    'responses' => ['200' => ['description' => 'Success'], '201' => ['description' => 'Created']],
                ];
            }
        }

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'LedgerCraft Enterprise ERP API',
                'version' => '1.0.0',
                'description' => 'Multi-Company Immutable Double-Entry Accounting, GST/TDS, Banking/FX, Assets & Payroll API',
            ],
            'paths' => $paths,
        ];
    }
}
