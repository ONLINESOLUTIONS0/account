<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table): void {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('ui_mode', ['SIMPLE', 'PRO'])->default('SIMPLE')->after('password');
            $table->string('locale', 16)->default('en')->after('ui_mode');
            $table->boolean('is_super_admin')->default(false)->after('locale');
        });

        Schema::table('companies', function (Blueprint $table): void {
            $table->enum('tenancy_mode', ['SHARED', 'ISOLATED_DB'])->default('SHARED')->after('gst_scheme');
            $table->string('database_name', 96)->nullable()->after('tenancy_mode');
        });

        Schema::create('company_users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('default_branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->enum('ui_mode_override', ['SIMPLE', 'PRO'])->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'user_id'], 'uq_company_users_pair');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_users');

        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['tenancy_mode', 'database_name']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['ui_mode', 'locale', 'is_super_admin']);
        });

        Schema::dropIfExists('personal_access_tokens');
    }
};
