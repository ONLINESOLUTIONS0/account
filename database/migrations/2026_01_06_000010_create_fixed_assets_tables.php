<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_asset_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->foreignId('asset_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('accum_dep_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('dep_expense_account_id')->constrained('accounts')->restrictOnDelete();
            $table->enum('default_book_method', ['SLM', 'WDV'])->default('SLM');
            $table->unsignedInteger('default_book_useful_life_months')->default(60);
            $table->unsignedInteger('default_residual_pct_bps')->default(500);
            $table->unsignedInteger('default_book_rate_bps')->nullable();
            $table->string('it_act_block_name', 100)->nullable();
            $table->unsignedInteger('default_it_act_rate_bps')->default(1500);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_fa_cat_code');
        });

        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('fixed_asset_categories')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->string('asset_code', 48);
            $table->string('name', 200);
            $table->string('serial_or_tag_no', 100)->nullable();
            $table->string('location_name', 150)->nullable();
            $table->enum('source_type', ['MANUAL', 'PURCHASE_BILL', 'OPENING'])->default('MANUAL');
            $table->foreignId('source_document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->foreignId('vendor_party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignId('capitalization_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->date('purchase_date');
            $table->date('put_to_use_date');
            $table->unsignedBigInteger('gross_cost_minor');
            $table->unsignedBigInteger('salvage_value_minor')->default(0);
            $table->unsignedBigInteger('accumulated_dep_book_minor')->default(0);
            $table->unsignedBigInteger('impairment_loss_minor')->default(0);
            $table->unsignedBigInteger('net_book_value_minor');
            $table->unsignedBigInteger('it_act_opening_wdv_minor');
            $table->unsignedBigInteger('it_act_accumulated_dep_minor')->default(0);
            $table->enum('book_method', ['SLM', 'WDV'])->default('SLM');
            $table->unsignedInteger('useful_life_months')->default(60);
            $table->unsignedInteger('book_rate_bps')->nullable();
            $table->string('it_act_block_name', 100)->nullable();
            $table->unsignedInteger('it_act_rate_bps')->default(1500);
            $table->enum('status', ['ACTIVE', 'FULLY_DEPRECIATED', 'DISPOSED', 'WRITTEN_OFF'])->default('ACTIVE');
            $table->date('disposal_date')->nullable();
            $table->unsignedBigInteger('disposal_proceeds_minor')->default(0);
            $table->bigInteger('disposal_gain_loss_minor')->default(0);
            $table->foreignId('disposal_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'asset_code'], 'uq_fa_asset_code');
            $table->index(['company_id', 'status', 'branch_id'], 'idx_fa_status_branch');
            $table->index(['source_document_id'], 'idx_fa_source_doc');
        });

        Schema::create('fixed_asset_depreciation_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->enum('regime', ['BOOKS_ACT', 'IT_ACT'])->default('BOOKS_ACT');
            $table->enum('method', ['SLM', 'WDV']);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedSmallInteger('days_used')->default(0);
            $table->unsignedBigInteger('opening_carrying_minor');
            $table->unsignedBigInteger('depreciation_minor');
            $table->unsignedBigInteger('closing_carrying_minor');
            $table->boolean('is_half_rate_applied')->default(false);
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->string('actor', 100)->default('system');
            $table->timestamps();

            $table->unique(['asset_id', 'regime', 'period_start', 'period_end'], 'uq_fa_dep_period');
            $table->index(['company_id', 'financial_year_id', 'regime'], 'idx_fa_dep_fy');
        });

        Schema::create('fixed_asset_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('asset_id')->constrained('fixed_assets')->cascadeOnDelete();
            $table->enum('movement_type', ['CAPITALIZATION', 'TRANSFER', 'IMPAIRMENT', 'DISPOSAL', 'WRITE_OFF']);
            $table->date('movement_date');
            $table->foreignId('from_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('from_cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->foreignId('to_cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->string('from_location', 150)->nullable();
            $table->string('to_location', 150)->nullable();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->bigInteger('gain_loss_minor')->default(0);
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->string('remarks', 300)->nullable();
            $table->string('actor', 100)->default('system');
            $table->timestamps();

            $table->index(['company_id', 'asset_id', 'movement_type'], 'idx_fa_mov_asset');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_asset_movements');
        Schema::dropIfExists('fixed_asset_depreciation_entries');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('fixed_asset_categories');
    }
};
