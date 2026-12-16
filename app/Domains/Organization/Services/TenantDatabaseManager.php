<?php

declare(strict_types=1);

namespace App\Domains\Organization\Services;

use App\Domains\Accounting\Exceptions\AccountingValidationException;
use App\Domains\Organization\Models\Company;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Resolves Dual-Tenancy database profiles (SHARED multi-tenant vs ISOLATED_DB enterprise tenant)
 * with strict database identifier sanitization.
 */
final class TenantDatabaseManager
{
    public function resolveProfile(Company $company): array
    {
        $mode = strtoupper((string) ($company->tenancy_mode ?? 'SHARED'));
        if ($mode !== 'ISOLATED_DB') {
            return [
                'tenancy_mode' => 'SHARED',
                'connection' => config('database.default', 'mysql'),
                'database' => config('database.connections.mysql.database'),
            ];
        }

        $dbName = $this->sanitizeDatabaseName((string) $company->database_name);

        return [
            'tenancy_mode' => 'ISOLATED_DB',
            'connection' => "tenant_{$company->id}",
            'database' => $dbName,
        ];
    }

    public function configureIsolatedConnection(Company $company): string
    {
        $profile = $this->resolveProfile($company);
        if ($profile['tenancy_mode'] !== 'ISOLATED_DB') {
            return $profile['connection'];
        }

        $base = config('database.connections.mysql', []);
        $base['database'] = $profile['database'];

        Config::set("database.connections.{$profile['connection']}", $base);
        DB::purge($profile['connection']);

        return $profile['connection'];
    }

    public function sanitizeDatabaseName(string $databaseName): string
    {
        $clean = trim($databaseName);
        if ($clean === '' || ! preg_match('/^[a-zA-Z0-9_]{3,64}$/', $clean)) {
            throw new AccountingValidationException(
                'Isolated tenant database_name must contain 3-64 alphanumeric or underscore characters.'
            );
        }

        return $clean;
    }
}
