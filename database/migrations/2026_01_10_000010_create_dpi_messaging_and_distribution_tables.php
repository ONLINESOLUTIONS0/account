<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dpi_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('provider_type', ['GSP_EINVOICE', 'GSP_EWAY', 'GSTN_IMS', 'RBI_AA', 'UPI_PG']);
            $table->string('reference_type', 48);
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->enum('mode', ['SANDBOX', 'LIVE'])->default('SANDBOX');
            $table->enum('status', ['SUCCESS', 'FAILED', 'PENDING'])->default('SUCCESS');
            $table->string('external_ref', 128)->nullable();
            $table->json('request_json')->nullable();
            $table->json('response_json')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'provider_type', 'status'], 'idx_dpi_sync_provider');
        });

        Schema::create('ims_invoice_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('gstr2b_entry_id')->nullable()->constrained('gstr2b_entries')->nullOnDelete();
            $table->string('supplier_gstin', 20);
            $table->string('invoice_no', 64);
            $table->date('invoice_date');
            $table->unsignedBigInteger('taxable_minor');
            $table->unsignedBigInteger('tax_minor');
            $table->enum('action_status', ['PENDING', 'ACCEPTED', 'REJECTED', 'DEEMED_RISK'])->default('PENDING');
            $table->date('cutoff_date');
            $table->string('acted_by', 120)->nullable();
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'supplier_gstin', 'invoice_no'], 'uq_ims_supplier_inv');
        });

        Schema::create('aa_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('bank_account_id')->nullable()->constrained('bank_accounts')->nullOnDelete();
            $table->string('consent_handle', 120);
            $table->string('consent_id', 120)->nullable();
            $table->string('fip_id', 64);
            $table->enum('status', ['PENDING', 'ACTIVE', 'REVOKED', 'EXPIRED'])->default('PENDING');
            $table->date('date_range_from');
            $table->date('date_range_to');
            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'consent_handle'], 'uq_aa_consent_handle');
        });

        Schema::create('outbound_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->enum('channel', ['WHATSAPP', 'EMAIL', 'SMS']);
            $table->string('recipient', 180);
            $table->string('template_code', 64);
            $table->json('payload_json');
            $table->enum('status', ['QUEUED', 'SENT', 'FAILED'])->default('QUEUED');
            $table->string('provider_message_id', 128)->nullable();
            $table->string('related_entity_type', 48)->nullable();
            $table->unsignedBigInteger('related_entity_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'channel', 'status'], 'idx_out_msg_channel');
        });

        Schema::create('warehouse_bins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('godown_id')->constrained('godowns')->cascadeOnDelete();
            $table->string('rack_code', 32);
            $table->string('bin_code', 32);
            $table->decimal('capacity_qty', 18, 6)->default('0.000000');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['godown_id', 'rack_code', 'bin_code'], 'uq_godown_rack_bin');
        });

        Schema::table('stock_cost_lots', function (Blueprint $table): void {
            $table->foreignId('bin_id')->nullable()->after('batch_id')->constrained('warehouse_bins')->nullOnDelete();
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->foreignId('bin_id')->nullable()->after('batch_id')->constrained('warehouse_bins')->nullOnDelete();
        });

        Schema::create('trade_schemes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 48);
            $table->string('name', 150);
            $table->enum('scheme_type', ['BUY_X_GET_Y', 'SLAB_DISCOUNT', 'RATE_DIFF_CLAIM']);
            $table->foreignId('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->decimal('min_qty', 18, 6)->default('1.000000');
            $table->decimal('free_qty', 18, 6)->default('0.000000');
            $table->unsignedInteger('discount_bps')->default(0);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_trade_scheme_code');
        });

        Schema::create('scheme_claims', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('trade_scheme_id')->constrained('trade_schemes')->restrictOnDelete();
            $table->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->date('claim_date');
            $table->unsignedBigInteger('claim_amount_minor');
            $table->enum('status', ['OPEN', 'SUBMITTED', 'SETTLED'])->default('OPEN');
            $table->foreignId('settlement_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('route_code', 32);
            $table->string('route_name', 120);
            $table->string('salesman_name', 120);
            $table->string('beat_day', 24)->default('DAILY');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'route_code'], 'uq_sales_route_code');
        });

        Schema::create('route_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('sales_route_id')->constrained('sales_routes')->cascadeOnDelete();
            $table->foreignId('party_id')->constrained('parties')->restrictOnDelete();
            $table->date('visit_date');
            $table->unsignedBigInteger('order_amount_minor')->default(0);
            $table->unsignedBigInteger('collection_minor')->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_visits');
        Schema::dropIfExists('sales_routes');
        Schema::dropIfExists('scheme_claims');
        Schema::dropIfExists('trade_schemes');

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bin_id');
        });
        Schema::table('stock_cost_lots', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('bin_id');
        });

        Schema::dropIfExists('warehouse_bins');
        Schema::dropIfExists('outbound_messages');
        Schema::dropIfExists('aa_consents');
        Schema::dropIfExists('ims_invoice_actions');
        Schema::dropIfExists('dpi_sync_logs');
    }
};
