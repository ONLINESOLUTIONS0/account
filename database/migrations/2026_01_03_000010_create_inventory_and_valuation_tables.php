<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 24);
            $table->string('name', 80);
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_units_company_code');
        });

        Schema::create('godowns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 150);
            $table->text('address')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_godowns_company_code');
        });

        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('item_type', ['GOODS', 'SERVICE', 'BUNDLE'])->default('GOODS');
            $table->string('sku', 64);
            $table->string('barcode', 64)->nullable();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->string('hsn_sac', 16)->nullable();
            $table->unsignedInteger('gst_rate_bps')->default(1800);
            $table->foreignId('base_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('secondary_unit_id')->nullable()->constrained('units')->restrictOnDelete();
            $table->enum('valuation_method', ['FIFO', 'AVCO', 'LIFO'])->default('FIFO');
            $table->boolean('track_batches')->default(false);
            $table->boolean('track_expiry')->default(false);
            $table->boolean('track_serials')->default(false);
            $table->boolean('allow_negative_stock')->default(false);
            $table->unsignedBigInteger('standard_cost_minor')->default(0);
            $table->unsignedBigInteger('selling_price_minor')->default(0);
            $table->unsignedBigInteger('mrp_minor')->default(0);
            $table->decimal('reorder_level_qty', 18, 6)->default('0.000000');
            $table->decimal('min_stock_qty', 18, 6)->default('0.000000');
            $table->decimal('max_stock_qty', 18, 6)->default('0.000000');
            $table->json('attributes_json')->nullable();
            $table->foreignId('inventory_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('sales_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignId('purchase_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'sku'], 'uq_items_company_sku');
            $table->index(['company_id', 'barcode'], 'idx_items_barcode');
        });

        Schema::create('unit_conversions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('item_id')->nullable()->constrained('items')->cascadeOnDelete();
            $table->foreignId('from_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('to_unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('conversion_factor', 18, 6);
            $table->timestamps();

            $table->index(['company_id', 'item_id', 'from_unit_id', 'to_unit_id'], 'idx_unit_conv_lookup');
        });

        Schema::create('item_bundle_components', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bundle_item_id')->constrained('items')->cascadeOnDelete();
            $table->foreignId('component_item_id')->constrained('items')->restrictOnDelete();
            $table->decimal('quantity', 18, 6);
            $table->timestamps();

            $table->unique(['bundle_item_id', 'component_item_id'], 'uq_bundle_comp');
        });

        Schema::create('item_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->string('batch_no', 64);
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->decimal('qty_on_hand', 18, 6)->default('0.000000');
            $table->timestamps();

            $table->unique(['company_id', 'item_id', 'godown_id', 'batch_no'], 'uq_item_batch_godown');
            $table->index(['company_id', 'expiry_date'], 'idx_batch_expiry');
        });

        Schema::create('item_serials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->nullOnDelete();
            $table->string('serial_no', 100);
            $table->enum('status', ['IN_STOCK', 'ISSUED_JOB_WORK', 'SOLD', 'RETURNED'])->default('IN_STOCK');
            $table->unsignedBigInteger('unit_cost_minor')->default(0);
            $table->foreignId('last_document_id')->nullable()->constrained('commercial_documents')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'item_id', 'serial_no'], 'uq_item_serial');
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->restrictOnDelete();
            $table->date('movement_date');
            $table->enum('movement_type', [
                'OPENING',
                'PURCHASE_IN',
                'SALES_OUT',
                'TRANSFER_OUT',
                'TRANSFER_IN',
                'ADJUSTMENT_IN',
                'ADJUSTMENT_OUT',
                'MFG_CONSUME',
                'MFG_PRODUCE',
                'JOB_WORK_ISSUE',
                'JOB_WORK_RECEIPT',
                'POS_OUT',
                'RETURN_IN',
                'RETURN_OUT',
            ]);
            $table->string('reference_type', 64)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->decimal('qty_delta', 18, 6);
            $table->unsignedBigInteger('unit_cost_minor')->default(0);
            $table->unsignedBigInteger('total_cost_minor')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'item_id', 'godown_id'], 'idx_stock_mov_item_godown');
            $table->index(['company_id', 'movement_date'], 'idx_stock_mov_date');
        });

        Schema::create('stock_cost_lots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->restrictOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('item_batches')->restrictOnDelete();
            $table->date('receipt_date');
            $table->foreignId('source_movement_id')->constrained('stock_movements')->restrictOnDelete();
            $table->decimal('original_qty', 18, 6);
            $table->decimal('remaining_qty', 18, 6);
            $table->unsignedBigInteger('unit_cost_minor');
            $table->boolean('is_exhausted')->default(false);
            $table->timestamps();

            $table->index(['company_id', 'item_id', 'godown_id', 'is_exhausted'], 'idx_cost_lots_open');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_cost_lots');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('item_serials');
        Schema::dropIfExists('item_batches');
        Schema::dropIfExists('item_bundle_components');
        Schema::dropIfExists('unit_conversions');
        Schema::dropIfExists('items');
        Schema::dropIfExists('godowns');
        Schema::dropIfExists('units');
    }
};
