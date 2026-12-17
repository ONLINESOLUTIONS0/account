<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('einvoice_records', function (Blueprint $table): void {
            $table->timestamp('ack_date')->useCurrent()->change();
        });

        Schema::table('eway_bills', function (Blueprint $table): void {
            $table->timestamp('ewb_date')->useCurrent()->change();
            $table->timestamp('valid_until')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Non-destructive column default alignment; no rollback required.
    }
};
