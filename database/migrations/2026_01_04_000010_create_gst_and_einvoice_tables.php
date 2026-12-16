<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gst_rate_slabs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('hsn_sac', 16);
            $table->string('description', 200);
            $table->unsignedInteger('gst_rate_bps');
            $table->unsignedInteger('cess_bps')->default(0);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_exempt')->default(false);
            $table->boolean('is_nil_rated')->default(false);
            $table->timestamps();

            $table->index(['company_id', 'hsn_sac', 'effective_from'], 'idx_gst_slab_hsn');
        });

        Schema::create('gstr2b_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('return_period', 6); // MMYYYY e.g. 042026
            $table->string('supplier_gstin', 20);
            $table->string('supplier_name', 200)->nullable();
            $table->string('invoice_no', 64);
            $table->date('invoice_date');
            $table->unsignedBigInteger('invoice_value_minor');
            $table->unsignedBigInteger('taxable_minor');
            $table->unsignedBigInteger('igst_minor')->default(0);
            $table->unsignedBigInteger('cgst_minor')->default(0);
            $table->unsignedBigInteger('sgst_minor')->default(0);
            $table->unsignedBigInteger('cess_minor')->default(0);
            $table->boolean('is_reverse_charge')->default(false);
            $table->boolean('itc_eligible')->default(true);
            $table->enum('ims_action', ['NONE', 'ACCEPTED', 'REJECTED', 'PENDING'])->default('NONE');
            $table->enum('recon_status', ['UNMATCHED', 'MATCHED', 'MISMATCHED', 'MISSING_IN_BOOKS'])->default('UNMATCHED');
            $table->foreignId('matched_document_id')->nullable()->constrained('commercial_documents')->nullOnDelete();
            $table->string('mismatch_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'branch_id', 'return_period'], 'idx_gstr2b_period');
            $table->index(['supplier_gstin', 'invoice_no'], 'idx_gstr2b_inv');
        });

        Schema::create('einvoice_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('document_id')->unique()->constrained('commercial_documents')->restrictOnDelete();
            $table->char('irn', 64)->unique();
            $table->string('ack_no', 32);
            $table->timestamp('ack_date')->useCurrent();
            $table->text('signed_qr_code');
            $table->json('nic_payload_json');
            $table->enum('status', ['GENERATED', 'CANCELLED'])->default('GENERATED');
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('eway_bills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('document_id')->constrained('commercial_documents')->restrictOnDelete();
            $table->string('ewb_no', 32)->unique();
            $table->timestamp('ewb_date')->useCurrent();
            $table->timestamp('valid_until')->nullable();
            $table->enum('transport_mode', ['ROAD', 'RAIL', 'AIR', 'SHIP'])->default('ROAD');
            $table->string('transporter_id', 20)->nullable();
            $table->string('transporter_name', 150)->nullable();
            $table->string('vehicle_no', 32)->nullable();
            $table->unsignedInteger('distance_km')->default(100);
            $table->json('ewb_payload_json');
            $table->enum('status', ['ACTIVE', 'CANCELLED', 'EXTENDED'])->default('ACTIVE');
            $table->timestamps();

            $table->index(['company_id', 'document_id'], 'idx_ewb_doc');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eway_bills');
        Schema::dropIfExists('einvoice_records');
        Schema::dropIfExists('gstr2b_entries');
        Schema::dropIfExists('gst_rate_slabs');
    }
};
