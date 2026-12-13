<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_fees', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('service_type', 40)->default('written_advice');
            $table->foreignId('category_id')->nullable()->constrained('expertise_categories')->nullOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('expertise_subcategories')->nullOnDelete();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->bigInteger('amount_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->bigInteger('platform_commission_minor')->default(0);
            $table->bigInteger('lawyer_payout_minor')->default(0);
            $table->char('currency', 3)->default('INR');
            $table->unsignedSmallInteger('followup_limit')->default(2);
            $table->unsignedSmallInteger('response_deadline_hours')->default(24);
            $table->unsignedSmallInteger('delivery_deadline_hours')->default(72);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('effective_from')->nullable();
            $table->timestampTz('effective_to')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('service_fees', 'service_fee_amount_check', 'amount_minor >= 0 AND tax_minor >= 0 AND total_minor >= 0');
            db_check('service_fees', 'service_fee_commission_check', 'platform_commission_minor >= 0 AND lawyer_payout_minor >= 0 AND platform_commission_minor <= amount_minor');
            db_check('service_fees', 'service_fee_followup_check', 'followup_limit IN (2, 3)');
            db_check('service_fees', 'service_fee_effective_check', 'effective_to IS NULL OR effective_from IS NULL OR effective_to > effective_from');
            db_index('service_fees', ['service_type', 'is_active', 'sort_order'], 'service_fee_active_sort_index');
            db_index('service_fees', ['category_id', 'subcategory_id'], 'service_fee_scope_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('service_fees');
    }
};
