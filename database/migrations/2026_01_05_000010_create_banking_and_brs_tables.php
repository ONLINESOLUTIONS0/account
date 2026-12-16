<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->string('bank_name', 150);
            $table->string('account_number', 48);
            $table->string('ifsc_code', 20)->nullable();
            $table->string('swift_code', 20)->nullable();
            $table->text('branch_address')->nullable();
            $table->enum('account_type', ['CURRENT', 'SAVINGS', 'CC_OD', 'ESCROW'])->default('CURRENT');
            $table->char('currency', 3)->default('INR');
            $table->string('upi_vpa', 120)->nullable();
            $table->string('upi_merchant_name', 120)->nullable();
            $table->string('upi_merchant_code', 10)->default('5999');
            $table->unsignedBigInteger('od_limit_minor')->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'account_id'], 'uq_bank_accounts_ledger');
            $table->index(['company_id', 'is_active'], 'idx_bank_accounts_active');
        });

        Schema::create('bank_statement_mappers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('profile_code', 48);
            $table->string('bank_name', 120);
            $table->enum('source_format', ['CSV', 'XLSX', 'OFX'])->default('CSV');
            $table->string('date_column', 64)->default('Date');
            $table->string('date_format', 32)->default('Y-m-d');
            $table->string('narration_column', 64)->default('Narration');
            $table->string('reference_column', 64)->nullable();
            $table->string('debit_column', 64)->nullable();
            $table->string('credit_column', 64)->nullable();
            $table->string('amount_column', 64)->nullable();
            $table->string('dr_cr_indicator_column', 64)->nullable();
            $table->string('balance_column', 64)->nullable();
            $table->unsignedSmallInteger('skip_rows')->default(0);
            $table->string('delimiter', 4)->default(',');
            $table->json('extra_config_json')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'profile_code'], 'uq_bank_mapper_code');
        });

        Schema::create('bank_statement_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->foreignId('mapper_id')->nullable()->constrained('bank_statement_mappers')->nullOnDelete();
            $table->enum('source_format', ['CSV', 'XLSX', 'OFX', 'MANUAL_ARRAY']);
            $table->string('file_name', 255)->nullable();
            $table->char('file_checksum', 64)->nullable();
            $table->date('statement_from');
            $table->date('statement_to');
            $table->unsignedInteger('total_lines')->default(0);
            $table->unsignedInteger('matched_lines')->default(0);
            $table->string('imported_by', 100)->default('system');
            $table->timestamps();

            $table->index(['bank_account_id', 'statement_from', 'statement_to'], 'idx_stmt_batch_range');
        });

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('bank_statement_batches')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->date('txn_date');
            $table->date('value_date')->nullable();
            $table->string('reference_no', 120)->nullable();
            $table->string('narration', 500);
            $table->enum('direction', ['DEPOSIT', 'WITHDRAWAL']);
            $table->unsignedBigInteger('amount_minor');
            $table->bigInteger('running_balance_minor')->nullable();
            $table->char('line_fingerprint', 64);
            $table->enum('recon_status', ['UNMATCHED', 'AUTO_MATCHED', 'MANUAL_MATCHED', 'VOUCHER_CREATED', 'IGNORED'])
                ->default('UNMATCHED');
            $table->foreignId('matched_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('matched_ledger_entry_id')->nullable()->constrained('ledger_entries')->restrictOnDelete();
            $table->unsignedBigInteger('matched_cheque_id')->nullable();
            $table->unsignedTinyInteger('match_confidence')->default(0);
            $table->string('match_rule', 64)->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->string('reconciled_by', 100)->nullable();
            $table->timestamps();

            $table->unique(['batch_id', 'line_no'], 'uq_stmt_batch_line');
            $table->index(['bank_account_id', 'recon_status', 'txn_date'], 'idx_stmt_line_recon');
            $table->index(['bank_account_id', 'line_fingerprint'], 'idx_stmt_line_fp');
            $table->index(['matched_ledger_entry_id'], 'idx_stmt_line_le');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statement_batches');
        Schema::dropIfExists('bank_statement_mappers');
        Schema::dropIfExists('bank_accounts');
    }
};
