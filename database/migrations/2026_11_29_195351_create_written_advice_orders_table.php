<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('written_advice_orders', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('service_order_id')->unique()->constrained('service_orders')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('lawyer_profile_id')->nullable()->constrained('lawyer_profiles')->restrictOnDelete();
            $table->foreignId('service_fee_id')->constrained('service_fees')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('expertise_categories')->nullOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('expertise_subcategories')->nullOnDelete();
            $table->string('status', 30)->default('pending_payment');
            $table->char('language', 2)->default('en');
            $table->string('subject', 200);
            $table->text('question');
            $table->unsignedSmallInteger('followup_limit')->default(2);
            $table->unsignedSmallInteger('followups_used')->default(0);
            $table->foreignId('deliverable_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->jsonb('price_snapshot')->default('{}');
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('assigned_at')->nullable();
            $table->timestampTz('response_deadline_at')->nullable();
            $table->timestampTz('delivery_deadline_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('refunded_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('written_advice_orders', 'written_advice_status_check', "status IN ('pending_payment','awaiting_lawyer','assigned','in_progress','delivered','completed','cancelled','refunded','rejected','expired','disputed')");
            db_check('written_advice_orders', 'written_advice_language_check', "language IN ('en','hi')");
            db_check('written_advice_orders', 'written_advice_followup_check', 'followup_limit IN (2, 3) AND followups_used >= 0 AND followups_used <= followup_limit');
            db_index('written_advice_orders', ['customer_id', 'created_at DESC'], 'written_advice_customer_index');
            db_index('written_advice_orders', ['lawyer_profile_id', 'status', 'created_at DESC'], 'written_advice_lawyer_index');
            db_index('written_advice_orders', ['status', 'response_deadline_at'], 'written_advice_response_deadline_index');
            db_index('written_advice_orders', ['status', 'delivery_deadline_at'], 'written_advice_delivery_deadline_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('written_advice_orders');
    }
};
