<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drafting_orders', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->nullOnDelete();
            $table->foreignId('assigned_lawyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('draft_type', 60);
            $table->char('language', 2)->default('en');
            $table->jsonb('inputs')->default('{}');
            $table->string('status', 24)->default('pending_payment');
            $table->text('failure_reason')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('drafting_orders', 'drafting_language_check', "language IN ('en','hi')");
            db_check('drafting_orders', 'drafting_status_check', "status IN ('pending_payment','ai_drafting','awaiting_review','lawyer_review','approved','delivered','completed','cancelled','refunded','failed')");
            db_index('drafting_orders', ['user_id', 'created_at DESC'], 'drafting_user_index');
            db_index('drafting_orders', ['status', 'assigned_lawyer_id'], 'drafting_lawyer_index');
        });

        Schema::create('drafting_versions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->constrained('drafting_orders')->restrictOnDelete();
            $table->unsignedSmallInteger('version_number');
            $table->string('author_role', 12);
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('content_path');
            $table->boolean('is_approved')->default(false);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('drafting_versions', 'drafting_author_role_check', "author_role IN ('ai','lawyer')");
            db_check('drafting_versions', 'drafting_approval_check', "is_approved = false OR (author_role = 'lawyer' AND approved_by IS NOT NULL AND approved_at IS NOT NULL)");
            $table->unique(['order_id', 'version_number'], 'drafting_version_unique');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('drafting_versions');
        Schema::dropIfExists('drafting_orders');
    }
};
