<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_ocr_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('source_channel', 32)->default('UPLOAD');
            $table->string('supplier_gstin', 20)->nullable();
            $table->string('supplier_name', 180)->nullable();
            $table->string('invoice_no', 64)->nullable();
            $table->date('invoice_date')->nullable();
            $table->unsignedBigInteger('detected_total_minor')->default(0);
            $table->unsignedSmallInteger('confidence_pct')->default(85);
            $table->json('extracted_json');
            $table->foreignId('predicted_expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('commercial_document_id')->nullable()->constrained('commercial_documents')->nullOnDelete();
            $table->enum('status', ['EXTRACTED', 'DRAFT_CREATED', 'FAILED'])->default('EXTRACTED');
            $table->timestamps();

            $table->index(['company_id', 'status'], 'idx_ai_ocr_status');
        });

        Schema::create('ai_anomaly_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('severity', ['HIGH', 'MEDIUM', 'LOW'])->default('MEDIUM');
            $table->string('category', 48);
            $table->string('entity_type', 48);
            $table->unsignedBigInteger('entity_id');
            $table->string('title', 180);
            $table->string('explanation', 400);
            $table->enum('status', ['OPEN', 'ACKNOWLEDGED', 'DISMISSED'])->default('OPEN');
            $table->timestamps();

            $table->index(['company_id', 'status', 'severity'], 'idx_ai_anomaly_open');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_anomaly_alerts');
        Schema::dropIfExists('ai_ocr_documents');
    }
};
