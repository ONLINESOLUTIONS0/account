<?php

declare(strict_types=1);

namespace App\Domains\Governance\Services;

use App\Domains\Governance\Models\AuditLog;
use Illuminate\Support\Facades\DB;

/**
 * Non-deletable, SHA-256 hash-chained MCA Audit Trail (Edit Log) service.
 */
final class AuditLogService
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function append(
        int $companyId,
        string $entityType,
        int|string $entityId,
        string $action,
        string $actor,
        ?array $before = null,
        ?array $after = null,
        ?string $ipAddress = null,
        ?string $createdAt = null,
    ): AuditLog {
        $timestamp = $createdAt ?? now('UTC')->format('Y-m-d\TH:i:s.u\Z');
        $entityIdStr = (string) $entityId;

        $lastRow = DB::table('audit_logs')
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first(['entry_hash']);

        $prevHash = $lastRow ? (string) $lastRow->entry_hash : self::GENESIS_HASH;
        $beforeJson = self::canonicalJson($before);
        $afterJson = self::canonicalJson($after);

        $entryHash = self::computeHash(
            prevHash: $prevHash,
            companyId: $companyId,
            entityType: $entityType,
            entityId: $entityIdStr,
            action: $action,
            actor: $actor,
            createdAt: $timestamp,
            beforeJson: $beforeJson,
            afterJson: $afterJson,
        );

        return AuditLog::query()->create([
            'company_id' => $companyId,
            'entity_type' => $entityType,
            'entity_id' => $entityIdStr,
            'action' => $action,
            'actor' => $actor,
            'ip_address' => $ipAddress,
            'before_json' => $before ? self::sortRecursive($before) : null,
            'after_json' => $after ? self::sortRecursive($after) : null,
            'prev_hash' => $prevHash,
            'entry_hash' => $entryHash,
            'created_at' => $timestamp,
        ]);
    }

    /**
     * @return array{valid: bool, message: string, count: int}
     */
    public function verifyChain(int $companyId): array
    {
        $rows = AuditLog::query()
            ->where('company_id', $companyId)
            ->orderBy('id')
            ->get();

        $expectedPrev = self::GENESIS_HASH;
        foreach ($rows as $row) {
            if ($row->prev_hash !== $expectedPrev) {
                return [
                    'valid' => false,
                    'message' => "Chain break at audit_log id={$row->id}: prev_hash mismatch.",
                    'count' => $rows->count(),
                ];
            }

            $expectedHash = self::computeHash(
                prevHash: $row->prev_hash,
                companyId: (int) $row->company_id,
                entityType: $row->entity_type,
                entityId: $row->entity_id,
                action: $row->action,
                actor: $row->actor,
                createdAt: $row->created_at,
                beforeJson: self::canonicalJson($row->before_json),
                afterJson: self::canonicalJson($row->after_json),
            );

            if ($row->entry_hash !== $expectedHash) {
                return [
                    'valid' => false,
                    'message' => "Tamper detected at audit_log id={$row->id}: entry_hash mismatch.",
                    'count' => $rows->count(),
                ];
            }

            $expectedPrev = $row->entry_hash;
        }

        return [
            'valid' => true,
            'message' => "Verified {$rows->count()} audit log entries.",
            'count' => $rows->count(),
        ];
    }

    public static function computeHash(
        string $prevHash,
        int $companyId,
        string $entityType,
        string $entityId,
        string $action,
        string $actor,
        string $createdAt,
        ?string $beforeJson,
        ?string $afterJson,
    ): string {
        $material = implode('|', [
            $prevHash,
            (string) $companyId,
            $entityType,
            $entityId,
            $action,
            $actor,
            $createdAt,
            $beforeJson ?? '',
            $afterJson ?? '',
        ]);

        return hash('sha256', $material);
    }

    private static function canonicalJson(?array $payload): ?string
    {
        if ($payload === null) {
            return null;
        }

        $sorted = self::sortRecursive($payload);

        return (string) json_encode($sorted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function sortRecursive(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        foreach ($value as $k => $v) {
            $value[$k] = self::sortRecursive($v);
        }

        return $value;
    }
}
