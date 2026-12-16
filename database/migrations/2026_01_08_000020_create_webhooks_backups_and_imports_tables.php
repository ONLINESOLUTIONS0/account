<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('target_url', 300);
            $table->string('secret_key', 120);
            $table->json('events_json');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'is_active'], 'idx_webhook_active');
        });

        Schema::create('webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->string('event_name', 64);
            $table->json('payload_json');
            $table->string('signature_header', 120);
            $table->unsignedSmallInteger('attempt_count')->default(1);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->enum('status', ['PENDING', 'DELIVERED', 'FAILED'])->default('PENDING');
            $table->text('response_body')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'event_name', 'status'], 'idx_webhook_deliv');
        });

        Schema::create('database_backups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('backup_no', 64)->unique();
            $table->enum('format', ['JSON_BUNDLE', 'SQL_DUMP'])->default('JSON_BUNDLE');
            $table->string('file_path', 300);
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->char('sha256_checksum', 64);
            $table->json('table_counts_json')->nullable();
            $table->enum('status', ['COMPLETED', 'VERIFIED', 'FAILED'])->default('COMPLETED');
            $table->string('created_by', 120)->default('system');
            $table->timestamps();
        });

        Schema::create('data_import_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('source_type', ['TALLY_XML', 'COA_CSV', 'PARTIES_CSV', 'OPENING_CSV']);
            $table->string('file_name', 200)->nullable();
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->json('summary_json')->nullable();
            $table->string('imported_by', 120)->default('system');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_import_jobs');
        Schema::dropIfExists('database_backups');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
