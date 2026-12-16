<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tds_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('tax_type', ['TDS', 'TCS'])->default('TDS');
            $table->string('section_code', 24);
            $table->string('description', 200);
            $table->unsignedInteger('rate_individual_bps');
            $table->unsignedInteger('rate_company_bps');
            $table->unsignedInteger('rate_no_pan_bps')->default(2000);
            $table->unsignedBigInteger('single_txn_threshold_minor')->default(0);
            $table->unsignedBigInteger('annual_threshold_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'section_code'], 'uq_tds_section_code');
        });

        Schema::create('tds_lower_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('tds_section_id')->constrained('tds_sections')->restrictOnDelete();
            $table->string('certificate_no', 64);
            $table->unsignedInteger('approved_rate_bps');
            $table->date('valid_from');
            $table->date('valid_to');
            $table->unsignedBigInteger('limit_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('tds_challans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->string('challan_no', 40);
            $table->string('bsr_code', 16);
            $table->date('payment_date');
            $table->string('section_code', 24);
            $table->unsignedBigInteger('tax_amount_minor');
            $table->unsignedBigInteger('interest_minor')->default(0);
            $table->unsignedBigInteger('total_paid_minor');
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'challan_no', 'payment_date'], 'uq_tds_challan');
        });

        Schema::create('tds_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('tds_section_id')->constrained('tds_sections')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('challan_id')->nullable()->constrained('tds_challans')->restrictOnDelete();
            $table->enum('tax_type', ['TDS', 'TCS'])->default('TDS');
            $table->date('deduction_date');
            $table->enum('quarter', ['Q1', 'Q2', 'Q3', 'Q4']);
            $table->unsignedBigInteger('gross_amount_minor');
            $table->unsignedInteger('applied_rate_bps');
            $table->unsignedBigInteger('tax_minor');
            $table->enum('status', ['DEDUCTED', 'DEPOSITED'])->default('DEDUCTED');
            $table->timestamps();

            $table->index(['company_id', 'financial_year_id', 'quarter'], 'idx_tds_fy_q');
            $table->index(['company_id', 'party_id', 'tds_section_id'], 'idx_tds_party_sec');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tds_entries');
        Schema::dropIfExists('tds_challans');
        Schema::dropIfExists('tds_lower_certificates');
        Schema::dropIfExists('tds_sections');
    }
};
