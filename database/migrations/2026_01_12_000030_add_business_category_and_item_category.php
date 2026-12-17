<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('business_category', 48)->default('GENERAL_RETAIL')->after('gst_scheme');
            $table->json('pos_settings_json')->nullable()->after('business_category');
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->string('category', 80)->nullable()->after('name');
            $table->index(['company_id', 'category'], 'idx_items_company_category');
        });

        Schema::table('pos_invoices', function (Blueprint $table): void {
            $table->string('service_mode', 32)->nullable()->after('bill_date');
            $table->string('order_reference', 80)->nullable()->after('service_mode');
        });
    }

    public function down(): void
    {
        Schema::table('pos_invoices', function (Blueprint $table): void {
            $table->dropColumn(['service_mode', 'order_reference']);
        });

        Schema::table('items', function (Blueprint $table): void {
            $table->dropIndex('idx_items_company_category');
            $table->dropColumn('category');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['business_category', 'pos_settings_json']);
        });
    }
};
