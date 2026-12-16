<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $docTypes = [
            'QUOTE',
            'SALES_ORDER',
            'DELIVERY_CHALLAN',
            'TAX_INVOICE',
            'EXPORT_INVOICE',
            'BILL_OF_SUPPLY',
            'CREDIT_NOTE',
            'PURCHASE_REQ',
            'PURCHASE_ORDER',
            'GRN',
            'PURCHASE_BILL',
            'DEBIT_NOTE',
        ];

        Schema::create('document_series', function (Blueprint $table) use ($docTypes): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->enum('doc_type', $docTypes);
            $table->string('prefix', 40);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->unsignedTinyInteger('padding')->default(4);
            $table->timestamps();

            $table->unique(['company_id', 'branch_id', 'financial_year_id', 'doc_type'], 'uq_doc_series_scope');
        });

        Schema::create('commercial_documents', function (Blueprint $table) use ($docTypes): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->enum('doc_type', $docTypes);
            $table->enum('flow_direction', ['SALES', 'PURCHASE']);
            $table->string('doc_no', 64);
            $table->date('doc_date');
            $table->date('due_date')->nullable();
            $table->date('acceptance_date')->nullable();
            $table->string('reference_no', 100)->nullable();
            $table->foreignId('source_document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->string('place_of_supply_state', 10);
            $table->boolean('is_reverse_charge')->default(false);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->char('currency', 3)->default('INR');
            $table->decimal('exchange_rate', 18, 6)->default('1.000000');
            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('taxable_minor')->default(0);
            $table->unsignedBigInteger('cgst_minor')->default(0);
            $table->unsignedBigInteger('sgst_minor')->default(0);
            $table->unsignedBigInteger('igst_minor')->default(0);
            $table->unsignedBigInteger('cess_minor')->default(0);
            $table->bigInteger('round_off_minor')->default(0);
            $table->unsignedBigInteger('grand_total_minor')->default(0);
            $table->unsignedBigInteger('settled_minor')->default(0);
            $table->enum('status', [
                'DRAFT',
                'PENDING_APPROVAL',
                'OPEN',
                'PARTIALLY_CONVERTED',
                'CONVERTED',
                'POSTED',
                'PARTIALLY_PAID',
                'PAID',
                'CANCELLED',
                'REJECTED',
            ])->default('DRAFT');
            $table->enum('portal_status', ['NONE', 'SENT', 'ACCEPTED', 'REJECTED'])->default('NONE');
            $table->string('salesman_code', 48)->nullable();
            $table->string('route_name', 100)->nullable();
            $table->string('credit_override_by', 100)->nullable();
            $table->text('credit_warning_note')->nullable();
            $table->text('notes')->nullable();
            $table->string('created_by', 100)->default('system');
            $table->timestamps();

            $table->unique(['company_id', 'financial_year_id', 'doc_type', 'doc_no'], 'uq_comm_doc_no');
            $table->index(['company_id', 'party_id', 'status'], 'idx_comm_doc_party');
            $table->index(['company_id', 'due_date'], 'idx_comm_doc_due');
        });

        Schema::create('commercial_document_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('commercial_documents')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->foreignId('source_line_id')->nullable()->constrained('commercial_document_lines')->nullOnDelete();
            $table->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            $table->string('item_code', 64)->nullable();
            $table->string('description', 300);
            $table->string('hsn_sac', 16)->nullable();
            $table->string('unit_name', 24)->default('NOS');
            $table->decimal('quantity', 18, 6);
            $table->decimal('converted_quantity', 18, 6)->default('0.000000');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedInteger('discount_bps')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('taxable_minor');
            $table->unsignedInteger('gst_rate_bps')->default(0);
            $table->unsignedBigInteger('cgst_minor')->default(0);
            $table->unsignedBigInteger('sgst_minor')->default(0);
            $table->unsignedBigInteger('igst_minor')->default(0);
            $table->unsignedBigInteger('cess_minor')->default(0);
            $table->unsignedBigInteger('line_total_minor');
            $table->timestamps();

            $table->unique(['document_id', 'line_no'], 'uq_comm_doc_line');
        });

        Schema::create('bill_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('commercial_documents')->restrictOnDelete();
            $table->enum('allocation_type', ['NEW_REF', 'AGAINST_REF', 'ADVANCE', 'ON_ACCOUNT']);
            $table->string('bill_ref_no', 64);
            $table->date('allocation_date');
            $table->enum('entry_type', ['DR', 'CR']);
            $table->unsignedBigInteger('amount_minor');
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'party_id', 'allocation_type'], 'idx_bill_alloc_party');
            $table->index(['document_id'], 'idx_bill_alloc_doc');
        });

        Schema::create('interest_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('document_id')->constrained('commercial_documents')->restrictOnDelete();
            $table->foreignId('voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('overdue_days');
            $table->unsignedBigInteger('principal_minor');
            $table->unsignedInteger('rate_bps');
            $table->enum('method', ['SIMPLE', 'COMPOUND_MONTHLY']);
            $table->unsignedBigInteger('interest_minor');
            $table->enum('status', ['CALCULATED', 'POSTED', 'WAIVED'])->default('CALCULATED');
            $table->timestamps();

            $table->index(['company_id', 'party_id'], 'idx_interest_party');
        });

        Schema::create('recurring_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('financial_year_id')->constrained('financial_years')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->enum('template_type', ['TAX_INVOICE', 'JOURNAL', 'PAYMENT', 'RECEIPT']);
            $table->string('code', 48);
            $table->string('name', 150);
            $table->enum('frequency', ['DAILY', 'WEEKLY', 'MONTHLY', 'QUARTERLY', 'YEARLY']);
            $table->date('start_date');
            $table->date('next_run_date');
            $table->date('end_date')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->boolean('auto_post')->default(true);
            $table->json('payload_json');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_recurring_code');
            $table->index(['company_id', 'is_active', 'next_run_date'], 'idx_recurring_due');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_templates');
        Schema::dropIfExists('interest_charges');
        Schema::dropIfExists('bill_allocations');
        Schema::dropIfExists('commercial_document_lines');
        Schema::dropIfExists('commercial_documents');
        Schema::dropIfExists('document_series');
    }
};
