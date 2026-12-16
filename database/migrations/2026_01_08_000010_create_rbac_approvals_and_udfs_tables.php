<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rbac_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('role_code', 48);
            $table->string('role_name', 120);
            $table->string('description', 255)->nullable();
            $table->json('permissions_json');
            $table->unsignedBigInteger('max_approval_amount_minor')->default(0);
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'role_code'], 'uq_rbac_role_code');
        });

        Schema::create('rbac_user_roles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('actor_identifier', 120);
            $table->foreignId('role_id')->constrained('rbac_roles')->cascadeOnDelete();
            $table->json('allowed_branch_ids_json')->nullable();
            $table->json('allowed_voucher_types_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'actor_identifier'], 'uq_rbac_actor_scope');
        });

        Schema::create('approval_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('entity_type', 48);
            $table->unsignedBigInteger('min_amount_minor')->default(0);
            $table->string('required_role_code', 48);
            $table->boolean('require_checker_diff_from_maker')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'entity_type', 'is_active'], 'idx_approval_rule_entity');
        });

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->string('entity_type', 48);
            $table->unsignedBigInteger('entity_id');
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('requested_by', 120);
            $table->timestamp('requested_at')->useCurrent();
            $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED'])->default('PENDING');
            $table->string('reviewed_by', 120)->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('remarks', 300)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status', 'entity_type'], 'idx_approval_req_status');
        });

        Schema::create('custom_field_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('target_entity', 48);
            $table->string('field_key', 64);
            $table->string('label', 120);
            $table->enum('field_type', ['TEXT', 'NUMBER', 'DATE', 'SELECT', 'BOOLEAN'])->default('TEXT');
            $table->boolean('is_required')->default(false);
            $table->json('options_json')->nullable();
            $table->string('default_value', 255)->nullable();
            $table->unsignedInteger('display_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'target_entity', 'field_key'], 'uq_udf_def');
        });

        Schema::create('custom_field_values', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('definition_id')->constrained('custom_field_definitions')->cascadeOnDelete();
            $table->string('entity_type', 48);
            $table->unsignedBigInteger('entity_id');
            $table->text('value_text')->nullable();
            $table->timestamps();

            $table->unique(['definition_id', 'entity_id'], 'uq_udf_val');
            $table->index(['company_id', 'entity_type', 'entity_id'], 'idx_udf_entity');
        });

        Schema::create('document_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('entity_type', 48);
            $table->unsignedBigInteger('entity_id');
            $table->string('original_filename', 255);
            $table->string('mime_type', 120)->default('application/octet-stream');
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->char('sha256_checksum', 64);
            $table->string('storage_path', 300);
            $table->string('uploaded_by', 120)->default('system');
            $table->timestamps();

            $table->index(['company_id', 'entity_type', 'entity_id'], 'idx_att_entity');
        });

        Schema::create('print_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('template_code', 48);
            $table->string('name', 150);
            $table->string('doc_type', 48);
            $table->enum('paper_size', ['A4', 'A5', 'THERMAL_80MM', 'THERMAL_58MM'])->default('A4');
            $table->boolean('is_default')->default(false);
            $table->json('style_json')->nullable();
            $table->json('layout_json')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'template_code'], 'uq_print_tpl_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_templates');
        Schema::dropIfExists('document_attachments');
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_field_definitions');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_rules');
        Schema::dropIfExists('rbac_user_roles');
        Schema::dropIfExists('rbac_roles');
    }
};
