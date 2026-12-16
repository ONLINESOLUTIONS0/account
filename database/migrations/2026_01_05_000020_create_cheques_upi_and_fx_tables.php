<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheque_books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->string('book_name', 100);
            $table->unsignedBigInteger('start_number');
            $table->unsignedBigInteger('end_number');
            $table->unsignedBigInteger('next_number');
            $table->unsignedTinyInteger('leaf_padding')->default(6);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'bank_account_id', 'is_active'], 'idx_cheque_books_bank');
        });

        Schema::create('cheque_instruments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->foreignId('cheque_book_id')->nullable()->constrained('cheque_books')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->enum('direction', ['ISSUED', 'RECEIVED']);
            $table->string('cheque_no', 32);
            $table->date('cheque_date');
            $table->date('issue_or_receive_date');
            $table->string('payee_or_drawer_name', 200);
            $table->string('drawee_bank_name', 150)->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->boolean('is_pdc')->default(false);
            $table->boolean('is_crossed_ac_payee')->default(true);
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->json('print_payload_json')->nullable();
            $table->enum('status', ['PDC_HOLD', 'ISSUED', 'DEPOSITED', 'CLEARED', 'BOUNCED', 'CANCELLED'])->default('ISSUED');
            $table->foreignId('initial_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('clearing_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('bounce_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->unsignedBigInteger('bounce_charges_minor')->default(0);
            $table->string('bounce_reason', 255)->nullable();
            $table->date('cleared_date')->nullable();
            $table->date('bounced_date')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'direction', 'status', 'cheque_date'], 'idx_cheque_pdc_status');
            $table->index(['company_id', 'cheque_no'], 'idx_cheque_number');
        });

        Schema::create('upi_payment_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->foreignId('pos_invoice_id')->nullable()->constrained('pos_invoices')->restrictOnDelete();
            $table->string('txn_ref', 48)->unique();
            $table->string('payee_vpa', 120);
            $table->string('payee_name', 120);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->string('purpose_note', 160)->default('Invoice Payment');
            $table->text('upi_uri');
            $table->char('payment_link_token', 32)->unique();
            $table->string('payment_link_url', 255);
            $table->enum('status', ['ACTIVE', 'PAID', 'EXPIRED', 'CANCELLED'])->default('ACTIVE');
            $table->string('utr_no', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('receipt_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status'], 'idx_upi_req_status');
        });

        Schema::create('currency_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->char('code', 3);
            $table->string('name', 80);
            $table->string('symbol', 12);
            $table->unsignedSmallInteger('scale')->default(100);
            $table->string('subunit_name', 32)->default('Cents');
            $table->boolean('is_base')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_currency_def_code');
        });

        Schema::create('fx_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->char('from_currency', 3);
            $table->char('to_currency', 3);
            $table->date('rate_date');
            $table->decimal('rate', 18, 6);
            $table->string('source', 48)->default('RBI_REF');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'from_currency', 'to_currency', 'rate_date', 'source'], 'uq_fx_rates_scope');
            $table->index(['company_id', 'from_currency', 'to_currency', 'rate_date'], 'idx_fx_rates_lookup');
        });

        Schema::create('fx_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->enum('event_type', ['INVOICE_BOOKING', 'SETTLEMENT_REALIZED', 'PERIOD_END_REVALUATION']);
            $table->char('foreign_currency', 3);
            $table->unsignedBigInteger('foreign_amount_minor');
            $table->decimal('booking_rate', 18, 6);
            $table->decimal('settlement_or_closing_rate', 18, 6);
            $table->unsignedBigInteger('booked_base_minor');
            $table->unsignedBigInteger('settled_or_revalued_base_minor');
            $table->bigInteger('fx_gain_loss_minor')->default(0);
            $table->date('event_date');
            $table->timestamps();

            $table->index(['company_id', 'event_type', 'event_date'], 'idx_fx_txn_type_date');
            $table->index(['document_id'], 'idx_fx_txn_doc');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_transactions');
        Schema::dropIfExists('fx_rates');
        Schema::dropIfExists('currency_definitions');
        Schema::dropIfExists('upi_payment_requests');
        Schema::dropIfExists('cheque_instruments');
        Schema::dropIfExists('cheque_books');
    }
};
