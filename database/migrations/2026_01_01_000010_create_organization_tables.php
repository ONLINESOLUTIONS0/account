<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 200);
            $table->string('legal_name', 200);
            $table->char('base_currency', 3)->default('INR');
            $table->unsignedSmallInteger('currency_scale')->default(100);
            $table->char('country_code', 2)->default('IN');
            $table->string('state_code', 10)->default('27');
            $table->string('pan', 20)->nullable();
            $table->enum('gst_scheme', ['REGULAR', 'COMPOSITION', 'UNREGISTERED'])->default('REGULAR');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name', 150);
            $table->string('gstin', 20)->nullable();
            $table->string('state_code', 10);
            $table->text('address')->nullable();
            $table->boolean('is_head_office')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_branches_company_code');
        });

        Schema::create('financial_years', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('code', 32);
            $table->date('start_date');
            $table->date('end_date');
            $table->date('lock_date')->nullable();
            $table->boolean('is_closed')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 100)->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'code'], 'uq_fy_company_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_years');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('companies');
    }
};
