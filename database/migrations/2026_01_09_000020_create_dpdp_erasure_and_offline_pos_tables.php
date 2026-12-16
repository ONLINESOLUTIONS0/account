<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dpdp_erasure_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('subject_type', ['PARTY', 'EMPLOYEE', 'USER']);
            $table->unsignedBigInteger('subject_id');
            $table->string('pseudonym_token', 64);
            $table->string('reason', 255);
            $table->string('requested_by', 120);
            $table->json('erased_fields_json');
            $table->enum('status', ['COMPLETED'])->default('COMPLETED');
            $table->timestamp('executed_at')->useCurrent();
            $table->timestamps();

            $table->index(['company_id', 'subject_type', 'subject_id'], 'idx_dpdp_subject');
        });

        Schema::table('pos_invoices', function (Blueprint $table): void {
            $table->string('idempotency_key', 100)->nullable()->after('receipt_no');
            $table->string('offline_bill_no', 64)->nullable()->after('idempotency_key');
            $table->unique(['company_id', 'idempotency_key'], 'uq_pos_idempotency');
        });
    }

    public function down(): void
    {
        Schema::table('pos_invoices', function (Blueprint $table): void {
            $table->dropUnique('uq_pos_idempotency');
            $table->dropColumn(['idempotency_key', 'offline_bill_no']);
        });

        Schema::dropIfExists('dpdp_erasure_requests');
    }
};
