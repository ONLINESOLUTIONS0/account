<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->foreignId('ledger_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->string('employee_code', 48);
            $table->string('full_name', 180);
            $table->string('designation', 100)->nullable();
            $table->string('department', 100)->nullable();
            $table->date('date_of_joining');
            $table->date('date_of_exit')->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('uan', 32)->nullable();
            $table->string('pf_number', 48)->nullable();
            $table->string('esic_ip_number', 32)->nullable();
            $table->string('pt_state_code', 10)->default('27');
            $table->enum('tax_regime', ['NEW', 'OLD'])->default('NEW');
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_account_no', 48)->nullable();
            $table->string('ifsc_code', 20)->nullable();
            $table->boolean('pf_applicable')->default(true);
            $table->boolean('pf_wage_cap_restricted')->default(true);
            $table->boolean('esic_applicable')->default(true);
            $table->boolean('pt_applicable')->default(true);
            $table->boolean('gratuity_applicable')->default(true);
            $table->unsignedBigInteger('annual_ctc_minor')->default(0);
            $table->enum('status', ['ACTIVE', 'ON_HOLD', 'EXITED'])->default('ACTIVE');
            $table->timestamps();

            $table->unique(['company_id', 'employee_code'], 'uq_emp_company_code');
            $table->index(['company_id', 'branch_id', 'status'], 'idx_emp_branch_status');
        });

        Schema::create('pay_heads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 120);
            $table->enum('head_type', ['EARNING', 'DEDUCTION', 'EMPLOYER_CONTRIBUTION']);
            $table->enum('statutory_category', [
                'BASIC', 'HRA', 'CONVEYANCE', 'BONUS_OVERTIME',
                'PF_EE', 'PF_ER', 'ESIC_EE', 'ESIC_ER', 'PT', 'TDS_192', 'GRATUITY', 'OTHER',
            ])->default('OTHER');
            $table->enum('calculation_type', ['FLAT', 'PCT_OF_BASIC', 'FORMULA_STATUTORY'])->default('FLAT');
            $table->unsignedInteger('default_rate_bps')->default(0);
            $table->boolean('is_taxable_income')->default(true);
            $table->boolean('affects_pf_wage')->default(false);
            $table->boolean('affects_esic_wage')->default(false);
            $table->foreignId('ledger_account_id')->constrained('accounts')->restrictOnDelete();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_pay_heads_code');
        });

        Schema::create('salary_structure_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('pay_head_id')->constrained('pay_heads')->restrictOnDelete();
            $table->unsignedBigInteger('monthly_amount_minor')->default(0);
            $table->unsignedInteger('percentage_bps')->default(0);
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['employee_id', 'pay_head_id', 'effective_from'], 'uq_emp_struct_item');
        });

        Schema::create('payroll_attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->char('pay_period', 7);
            $table->unsignedTinyInteger('calendar_days')->default(30);
            $table->decimal('days_worked', 8, 2);
            $table->decimal('paid_leave_days', 8, 2)->default('0.00');
            $table->decimal('lop_days', 8, 2)->default('0.00');
            $table->decimal('overtime_hours', 8, 2)->default('0.00');
            $table->unsignedBigInteger('overtime_rate_minor')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'pay_period'], 'uq_emp_attendance_period');
        });

        Schema::create('payroll_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->string('run_no', 64);
            $table->char('pay_period', 7);
            $table->date('run_date');
            $table->unsignedInteger('employee_count')->default(0);
            $table->unsignedBigInteger('total_gross_minor')->default(0);
            $table->unsignedBigInteger('total_ee_deductions_minor')->default(0);
            $table->unsignedBigInteger('total_employer_stat_minor')->default(0);
            $table->unsignedBigInteger('total_net_pay_minor')->default(0);
            $table->enum('status', ['DRAFT', 'POSTED', 'PAID'])->default('DRAFT');
            $table->foreignId('salary_journal_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('payout_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->string('actor', 100)->default('system');
            $table->timestamps();

            $table->unique(['company_id', 'run_no'], 'uq_payroll_run_no');
            $table->index(['company_id', 'pay_period'], 'idx_payroll_run_period');
        });

        Schema::create('payslips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->restrictOnDelete();
            $table->char('pay_period', 7);
            $table->unsignedTinyInteger('calendar_days')->default(30);
            $table->decimal('payable_days', 8, 2);
            $table->unsignedBigInteger('gross_earnings_minor')->default(0);
            $table->unsignedBigInteger('pf_employee_minor')->default(0);
            $table->unsignedBigInteger('pf_employer_minor')->default(0);
            $table->unsignedBigInteger('esic_employee_minor')->default(0);
            $table->unsignedBigInteger('esic_employer_minor')->default(0);
            $table->unsignedBigInteger('professional_tax_minor')->default(0);
            $table->unsignedBigInteger('tds_192_minor')->default(0);
            $table->unsignedBigInteger('gratuity_accrual_minor')->default(0);
            $table->unsignedBigInteger('other_deductions_minor')->default(0);
            $table->unsignedBigInteger('total_deductions_minor')->default(0);
            $table->unsignedBigInteger('net_pay_minor')->default(0);
            $table->enum('payment_status', ['UNPAID', 'PAID'])->default('UNPAID');
            $table->json('payslip_payload_json')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'pay_period'], 'uq_payslip_emp_period');
        });

        Schema::create('payslip_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payslip_id')->constrained('payslips')->cascadeOnDelete();
            $table->foreignId('pay_head_id')->constrained('pay_heads')->restrictOnDelete();
            $table->string('head_code', 48);
            $table->string('head_name', 120);
            $table->string('head_type', 32);
            $table->string('statutory_category', 32);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_lines');
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_attendance_records');
        Schema::dropIfExists('salary_structure_items');
        Schema::dropIfExists('pay_heads');
        Schema::dropIfExists('employees');
    }
};
