<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->enum('party_type', ['CUSTOMER', 'VENDOR', 'BOTH']);
            $table->string('code', 48);
            $table->string('name', 200);
            $table->string('legal_name', 200)->nullable();
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->enum('gst_registration_type', [
                'REGULAR', 'COMPOSITION', 'UNREGISTERED', 'CONSUMER', 'SEZ', 'EXPORT',
            ])->default('REGULAR');
            $table->string('place_of_supply_state', 10)->default('27');
            $table->string('email', 180)->nullable();
            $table->string('phone', 32)->nullable();
            $table->unsignedBigInteger('credit_limit_minor')->default(0);
            $table->unsignedSmallInteger('credit_days')->default(0);
            $table->enum('credit_control_mode', ['NONE', 'WARN', 'BLOCK', 'REQUIRE_APPROVAL'])->default('WARN');
            $table->unsignedInteger('interest_rate_bps')->default(0);
            $table->enum('interest_method', ['NONE', 'SIMPLE', 'COMPOUND_MONTHLY'])->default('NONE');
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->boolean('is_msme')->default(false);
            $table->enum('msme_type', ['NONE', 'MICRO', 'SMALL', 'MEDIUM'])->default('NONE');
            $table->string('udyam_number', 40)->nullable();
            $table->string('salesman_code', 48)->nullable();
            $table->string('route_name', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_parties_company_code');
            $table->index(['company_id', 'party_type', 'is_active'], 'idx_parties_type');
        });

        Schema::create('party_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $table->enum('address_type', ['BILLING', 'SHIPPING', 'BOTH'])->default('BOTH');
            $table->string('label', 100)->default('Primary');
            $table->string('line1', 255);
            $table->string('line2', 255)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_code', 10);
            $table->string('postal_code', 20)->nullable();
            $table->char('country_code', 2)->default('IN');
            $table->string('gstin', 20)->nullable();
            $table->boolean('is_default_billing')->default(false);
            $table->boolean('is_default_shipping')->default(false);
            $table->timestamps();
        });

        Schema::create('party_portal_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('label', 100)->default('Client Portal');
            $table->boolean('can_accept_quotes')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_portal_tokens');
        Schema::dropIfExists('party_addresses');
        Schema::dropIfExists('parties');
    }
};
