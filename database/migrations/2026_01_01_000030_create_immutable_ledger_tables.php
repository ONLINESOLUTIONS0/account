<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $voucherTypes = [
            'CONTRA',
            'PAYMENT',
            'RECEIPT',
            'JOURNAL',
            'SALES',
            'PURCHASE',
            'CREDIT_NOTE',
            'DEBIT_NOTE',
            'MEMO',
            'STOCK_JOURNAL',
            'MANUFACTURING',
        ];

        Schema::create('voucher_series', function (Blueprint $table) use ($voucherTypes): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->enum('voucher_type', $voucherTypes);
            $table->string('prefix', 40);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(4);
            $table->timestamps();

            $table->unique(['company_id', 'branch_id', 'financial_year_id', 'voucher_type'], 'uq_voucher_series_scope');
        });

        Schema::create('vouchers', function (Blueprint $table) use ($voucherTypes): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->enum('voucher_type', $voucherTypes);
            $table->string('voucher_no', 64);
            $table->date('voucher_date');
            $table->string('reference_no', 100)->nullable();
            $table->text('narration');
            $table->enum('status', ['DRAFT', 'PENDING_APPROVAL', 'POSTED', 'REVERSED', 'CANCELLED'])->default('DRAFT');
            $table->boolean('is_non_posting')->default(false);
            $table->string('idempotency_key', 100)->nullable();
            $table->foreignId('reverses_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('reversed_by_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->string('created_by', 100)->default('system');
            $table->string('approved_by', 100)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'financial_year_id', 'voucher_type', 'voucher_no'], 'uq_vouchers_number');
            $table->unique(['company_id', 'idempotency_key'], 'uq_vouchers_idempotency');
            $table->index(['company_id', 'voucher_date', 'status'], 'idx_vouchers_company_date');
            $table->index(['financial_year_id', 'voucher_type', 'status'], 'idx_vouchers_fy_type');
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->enum('entry_type', ['DR', 'CR']);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->decimal('exchange_rate', 18, 6)->default('1.000000');
            $table->unsignedBigInteger('base_amount_minor');
            $table->string('line_narration', 500)->default('');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['voucher_id', 'line_no'], 'uq_ledger_entries_line');
            $table->index(['company_id', 'account_id'], 'idx_ledger_entries_account');
            $table->index(['voucher_id'], 'idx_ledger_entries_voucher');
        });

        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT chk_ledger_amounts CHECK (amount_minor > 0 AND base_amount_minor > 0 AND exchange_rate > 0)');

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('entity_type', 64);
            $table->string('entity_id', 64);
            $table->string('action', 48);
            $table->string('actor', 100);
            $table->string('ip_address', 45)->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->char('prev_hash', 64);
            $table->char('entry_hash', 64)->unique();
            $table->string('created_at', 40);

            $table->index(['company_id', 'entity_type', 'entity_id'], 'idx_audit_logs_entity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('voucher_series');
    }
};
