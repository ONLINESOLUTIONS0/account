<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->enum('root_type', ['ASSET', 'LIABILITY', 'EQUITY', 'INCOME', 'EXPENSE']);
            $table->enum('nature', ['BS', 'PL']);
            $table->foreignId('parent_group_id')->nullable()->constrained('account_groups')->restrictOnDelete();
            $table->boolean('affects_gross_profit')->default(false);
            $table->unsignedInteger('display_order')->default(100);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_acc_groups_code');
            $table->unique(['company_id', 'name'], 'uq_acc_groups_name');
        });

        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('group_id')->constrained('account_groups')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 180);
            $table->enum('normal_balance', ['DR', 'CR']);
            $table->string('account_subtype', 48)->default('GENERAL');
            $table->unsignedBigInteger('opening_balance_minor')->default(0);
            $table->enum('opening_balance_type', ['DR', 'CR'])->default('DR');
            $table->char('currency', 3)->default('INR');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_accounts_code');
            $table->unique(['company_id', 'name'], 'uq_accounts_name');
            $table->index(['company_id', 'group_id'], 'idx_accounts_company_group');
        });

        Schema::create('cost_centres', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->string('category', 64)->default('PRIMARY');
            $table->foreignId('parent_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_cost_centres_code');
        });

        Schema::create('budgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->enum('period_type', ['ANNUAL', 'QUARTERLY', 'MONTHLY'])->default('ANNUAL');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_budgets_code');
        });

        Schema::create('budget_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('budget_id')->constrained('budgets')->cascadeOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();

            $table->index(['budget_id', 'account_id'], 'idx_budget_lines_account');
        });

        Schema::create('account_opening_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->unsignedBigInteger('opening_balance_minor')->default(0);
            $table->enum('opening_balance_type', ['DR', 'CR'])->default('DR');
            $table->timestamps();

            $table->unique(['financial_year_id', 'account_id'], 'uq_fy_account_opening');
            $table->index(['company_id', 'financial_year_id'], 'idx_opening_company_fy');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_opening_balances');
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('cost_centres');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('account_groups');
    }
};
