<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_sessions', function (Blueprint $table): void {
            $table->unsignedBigInteger('cash_in_minor')->default(0)->after('card_sales_minor');
            $table->unsignedBigInteger('cash_out_minor')->default(0)->after('cash_in_minor');
        });

        Schema::table('pos_invoices', function (Blueprint $table): void {
            $table->unsignedBigInteger('price_list_id')->nullable()->after('party_id');
            $table->unsignedBigInteger('return_voucher_id')->nullable()->after('voucher_id');
            $table->unsignedBigInteger('discount_minor')->default(0)->after('bill_date');
            $table->enum('status', ['COMPLETED', 'RETURNED'])->default('COMPLETED')->after('grand_total_minor');
            $table->timestamp('returned_at')->nullable()->after('status');
            $table->string('return_reason', 255)->nullable()->after('returned_at');

            $table->foreign('price_list_id')->references('id')->on('price_lists')->nullOnDelete();
            $table->foreign('return_voucher_id')->references('id')->on('vouchers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_invoices', function (Blueprint $table): void {
            $table->dropForeign(['price_list_id']);
            $table->dropForeign(['return_voucher_id']);
            $table->dropColumn(['price_list_id', 'return_voucher_id', 'discount_minor', 'status', 'returned_at', 'return_reason']);
        });

        Schema::table('pos_sessions', function (Blueprint $table): void {
            $table->dropColumn(['cash_in_minor', 'cash_out_minor']);
        });
    }
};
