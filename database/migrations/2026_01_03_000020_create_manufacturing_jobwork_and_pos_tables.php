<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('finished_item_id')->constrained('items')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->decimal('output_qty', 18, 6)->default('1.000000');
            $table->unsignedBigInteger('overhead_cost_minor')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_boms_company_code');
        });

        Schema::create('bom_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bom_id')->constrained('boms')->cascadeOnDelete();
            $table->foreignId('component_item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('qty_required', 18, 6);
            $table->unsignedInteger('scrap_pct_bps')->default(0);
            $table->boolean('is_byproduct')->default(false);
            $table->unsignedBigInteger('byproduct_credit_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('job_work_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->enum('direction', ['OUTWARD', 'INWARD'])->default('OUTWARD');
            $table->string('challan_no', 64);
            $table->date('challan_date');
            $table->date('expected_return_date')->nullable();
            $table->foreignId('finished_item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('expected_finished_qty', 18, 6);
            $table->decimal('received_finished_qty', 18, 6)->default('0.000000');
            $table->unsignedBigInteger('labor_charge_minor')->default(0);
            $table->enum('status', ['OPEN', 'PARTIALLY_RETURNED', 'CLOSED', 'CANCELLED'])->default('OPEN');
            $table->timestamps();

            $table->unique(['company_id', 'challan_no'], 'uq_job_work_challan');
        });

        Schema::create('job_work_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_work_order_id')->constrained('job_work_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('issued_qty', 18, 6);
            $table->decimal('consumed_qty', 18, 6)->default('0.000000');
            $table->decimal('scrap_qty', 18, 6)->default('0.000000');
            $table->unsignedBigInteger('issued_cost_minor')->default(0);
            $table->timestamps();
        });

        Schema::create('price_lists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 120);
            $table->enum('tier', ['RETAIL', 'WHOLESALE', 'DEALER', 'CUSTOM'])->default('RETAIL');
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_price_lists_code');
        });

        Schema::create('price_list_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('price_list_id')->constrained('price_lists')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->decimal('min_qty', 18, 6)->default('1.000000');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedInteger('discount_bps')->default(0);
            $table->timestamps();

            $table->index(['price_list_id', 'item_id', 'min_qty'], 'idx_price_list_lookup');
        });

        Schema::create('pos_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->string('counter_code', 32);
            $table->string('cashier_name', 100);
            $table->unsignedBigInteger('opening_cash_minor')->default(0);
            $table->unsignedBigInteger('cash_sales_minor')->default(0);
            $table->unsignedBigInteger('upi_sales_minor')->default(0);
            $table->unsignedBigInteger('card_sales_minor')->default(0);
            $table->unsignedBigInteger('expected_cash_minor')->default(0);
            $table->unsignedBigInteger('counted_cash_minor')->nullable();
            $table->bigInteger('cash_variance_minor')->default(0);
            $table->enum('status', ['OPEN', 'CLOSED'])->default('OPEN');
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'idx_pos_sessions_status');
        });

        Schema::create('pos_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('pos_session_id')->constrained('pos_sessions')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->string('receipt_no', 64);
            $table->date('bill_date');
            $table->unsignedBigInteger('taxable_minor');
            $table->unsignedBigInteger('cgst_minor')->default(0);
            $table->unsignedBigInteger('sgst_minor')->default(0);
            $table->unsignedBigInteger('grand_total_minor');
            $table->json('payments_json');
            $table->json('thermal_payload_json');
            $table->timestamps();

            $table->unique(['company_id', 'receipt_no'], 'uq_pos_receipt_no');
        });

        Schema::table('commercial_documents', function (Blueprint $table): void {
            $table->foreignId('godown_id')->nullable()->after('branch_id')->constrained('godowns')->restrictOnDelete();
        });

        Schema::table('commercial_document_lines', function (Blueprint $table): void {
            $table->foreignId('item_id')->nullable()->after('cost_centre_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('godown_id')->nullable()->after('item_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->after('godown_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->after('unit_id')->constrained('item_batches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('commercial_document_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('batch_id');
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('godown_id');
            $table->dropConstrainedForeignId('item_id');
        });
        Schema::table('commercial_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('godown_id');
        });

        Schema::dropIfExists('pos_invoices');
        Schema::dropIfExists('pos_sessions');
        Schema::dropIfExists('price_list_items');
        Schema::dropIfExists('price_lists');
        Schema::dropIfExists('job_work_materials');
        Schema::dropIfExists('job_work_orders');
        Schema::dropIfExists('bom_components');
        Schema::dropIfExists('boms');
    }
};
