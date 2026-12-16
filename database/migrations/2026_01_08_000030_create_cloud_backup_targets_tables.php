<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backup_destinations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 120);
            $table->enum('provider_type', [
                'LOCAL',
                'GOOGLE_DRIVE',
                'ONEDRIVE',
                'DROPBOX',
                'AWS_S3',
                'NEXTCLOUD_WEBDAV',
                'SFTP_CUSTOM',
            ]);
            $table->string('folder_or_bucket', 200)->nullable();
            $table->string('region', 64)->nullable();
            $table->string('endpoint_url', 300)->nullable();
            $table->text('credentials_encrypted')->nullable();
            $table->string('schedule_cron', 32)->default('DAILY_0200');
            $table->unsignedSmallInteger('retention_count')->default(14);
            $table->boolean('is_encrypted')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name'], 'uq_backup_dest_name');
            $table->index(['company_id', 'provider_type', 'is_active'], 'idx_backup_dest_provider');
        });

        Schema::table('database_backups', function (Blueprint $table): void {
            $table->foreignId('destination_id')->nullable()->after('company_id')->constrained('backup_destinations')->nullOnDelete();
            $table->string('provider_type', 32)->default('LOCAL')->after('destination_id');
            $table->string('remote_file_id', 255)->nullable()->after('file_path');
            $table->string('remote_url', 500)->nullable()->after('remote_file_id');
            $table->boolean('is_encrypted')->default(false)->after('sha256_checksum');
            $table->enum('sync_status', ['LOCAL_ONLY', 'SYNCED', 'FAILED', 'PENDING_UPLOAD'])->default('LOCAL_ONLY')->after('status');
            $table->text('sync_error')->nullable()->after('sync_status');
        });
    }

    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('destination_id');
            $table->dropColumn([
                'provider_type',
                'remote_file_id',
                'remote_url',
                'is_encrypted',
                'sync_status',
                'sync_error',
            ]);
        });

        Schema::dropIfExists('backup_destinations');
    }
};
