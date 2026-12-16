<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 180);
            $table->char('reporting_currency', 3)->default('INR');
            $table->timestamps();
        });

        Schema::create('company_group_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_group_id')->constrained('company_groups')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('role', ['PARENT', 'SUBSIDIARY'])->default('SUBSIDIARY');
            $table->unsignedInteger('ownership_bps')->default(10000);
            $table->timestamps();

            $table->unique(['company_group_id', 'company_id'], 'uq_group_member');
        });

        Schema::create('intercompany_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_group_id')->constrained('company_groups')->cascadeOnDelete();
            $table->foreignId('seller_company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('buyer_company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('seller_voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('buyer_voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->date('txn_date');
            $table->timestamps();
        });

        Schema::create('revenue_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->enum('schedule_type', ['DEFERRED_REVENUE', 'PREPAID_EXPENSE']);
            $table->string('contract_ref', 64);
            $table->foreignId('deferred_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('recognition_account_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedBigInteger('total_amount_minor');
            $table->unsignedSmallInteger('periods_count');
            $table->date('start_date');
            $table->enum('status', ['ACTIVE', 'COMPLETED'])->default('ACTIVE');
            $table->timestamps();

            $table->unique(['company_id', 'contract_ref'], 'uq_rev_sched_ref');
        });

        Schema::create('revenue_schedule_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('revenue_schedule_id')->constrained('revenue_schedules')->cascadeOnDelete();
            $table->unsignedSmallInteger('period_no');
            $table->date('recognition_date');
            $table->unsignedBigInteger('amount_minor');
            $table->enum('status', ['PENDING', 'RECOGNIZED'])->default('PENDING');
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('landed_cost_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->string('voucher_no', 64);
            $table->date('cost_date');
            $table->enum('allocation_basis', ['VALUE', 'QUANTITY'])->default('VALUE');
            $table->unsignedBigInteger('total_charge_minor');
            $table->foreignId('clearing_account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('journal_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'voucher_no'], 'uq_landed_cost_no');
        });

        Schema::create('landed_cost_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('landed_cost_voucher_id')->constrained('landed_cost_vouchers')->cascadeOnDelete();
            $table->foreignId('stock_cost_lot_id')->constrained('stock_cost_lots')->restrictOnDelete();
            $table->unsignedBigInteger('allocated_charge_minor');
            $table->unsignedBigInteger('old_unit_cost_minor');
            $table->unsignedBigInteger('new_unit_cost_minor');
            $table->timestamps();
        });

        Schema::create('work_centres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->unsignedBigInteger('hourly_cost_minor')->default(0);
            $table->decimal('daily_capacity_hours', 8, 2)->default('8.00');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_work_centre_code');
        });

        Schema::create('mrp_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('run_no', 64);
            $table->date('run_date');
            $table->json('demand_json');
            $table->json('net_requirements_json');
            $table->enum('status', ['PLANNED', 'EXECUTED'])->default('PLANNED');
            $table->timestamps();

            $table->unique(['company_id', 'run_no'], 'uq_mrp_run_no');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mrp_runs');
        Schema::dropIfExists('work_centres');
        Schema::dropIfExists('landed_cost_items');
        Schema::dropIfExists('landed_cost_vouchers');
        Schema::dropIfExists('revenue_schedule_lines');
        Schema::dropIfExists('revenue_schedules');
        Schema::dropIfExists('intercompany_links');
        Schema::dropIfExists('company_group_members');
        Schema::dropIfExists('company_groups');
    }
};
