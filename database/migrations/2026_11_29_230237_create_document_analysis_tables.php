<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_analysis_orders', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('attachment_id')->constrained('attachments')->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->nullOnDelete();
            $table->foreignId('assigned_lawyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('language', 2)->default('en');
            $table->boolean('lawyer_review_requested')->default(false);
            $table->string('status', 24)->default('pending_payment');
            $table->text('failure_reason')->nullable();
            $table->timestampTz('retention_until')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('document_analysis_orders', 'document_analysis_language_check', "language IN ('en','hi')");
            db_check('document_analysis_orders', 'document_analysis_status_check', "status IN ('pending_payment','processing','completed','extraction_failed','analysis_failed','cancelled','refunded')");
            db_index('document_analysis_orders', ['user_id', 'created_at DESC'], 'document_analysis_user_index');
            db_index('document_analysis_orders', ['status', 'assigned_lawyer_id'], 'document_analysis_lawyer_index');
        });

        Schema::create('document_analysis_results', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('order_id')->unique()->constrained('document_analysis_orders')->restrictOnDelete();
            $table->text('classification')->nullable();
            $table->jsonb('parties')->default('[]');
            $table->jsonb('dates')->default('[]');
            $table->jsonb('clauses')->default('[]');
            $table->jsonb('provisions')->default('[]');
            $table->jsonb('risks')->default('[]');
            $table->jsonb('missing_information')->default('[]');
            $table->jsonb('next_steps')->default('[]');
            $table->char('language', 2)->default('en');
            $table->text('extracted_text_path')->nullable();
            $table->boolean('advocate_reviewed')->default(false);
            $table->foreignId('advocate_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('advocate_reviewed_at')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('document_analysis_results', 'document_analysis_result_language_check', "language IN ('en','hi')");
            db_check('document_analysis_results', 'document_analysis_review_check', 'advocate_reviewed = false OR (advocate_reviewed_by IS NOT NULL AND advocate_reviewed_at IS NOT NULL)');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('document_analysis_results');
        Schema::dropIfExists('document_analysis_orders');
    }
};
