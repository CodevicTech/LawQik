<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('promotional_offers', function (Blueprint $table): void {
            $table->string('applies_to_service', 30)->default('all');
            $table->foreignId('category_id')->nullable()->constrained('expertise_categories')->nullOnDelete();
            $table->boolean('first_purchase_only')->default(false);
            $table->unsignedInteger('minimum_quantity')->default(1);
            $table->boolean('combinable')->default(false);
            $table->bigInteger('campaign_budget_minor')->nullable();
            $table->string('customer_group', 20)->default('all');
            $table->jsonb('metadata')->default('{}');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('coupon_id')->nullable()->constrained('promotional_offers')->nullOnDelete();
            $table->bigInteger('discount_minor')->default(0);
        });

        Schema::create('coupon_redemptions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('coupon_id')->constrained('promotional_offers')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->nullOnDelete();
            $table->string('service_type', 30);
            $table->bigInteger('original_amount_minor');
            $table->bigInteger('discount_minor');
            $table->bigInteger('final_amount_minor');
            $table->bigInteger('commission_minor')->default(0);
            $table->char('currency', 3)->default('INR');
            $table->string('status', 20)->default('applied');
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('coupon_redemptions', 'coupon_redemption_amount_check', 'original_amount_minor >= 0 AND discount_minor >= 0 AND final_amount_minor >= 0 AND commission_minor >= 0');
            db_check('coupon_redemptions', 'coupon_redemption_status_check', "status IN ('applied','released','refunded')");
            db_index('coupon_redemptions', ['coupon_id', 'user_id'], 'coupon_redemption_user_index');
            db_index('coupon_redemptions', ['user_id', 'created_at DESC'], 'coupon_redemption_customer_index');
        });

        db_check('promotional_offers', 'promotional_offer_service_check', "applies_to_service IN ('all','consultation','written_advice','document_analysis','drafting','ai_credits')");
        db_check('promotional_offers', 'promotional_offer_group_check', "customer_group IN ('all','new','returning')");
        db_check('promotional_offers', 'promotional_offer_discount_type_check', "discount_type IN ('fixed','percent')");
        db_check('promotional_offers', 'promotional_offer_budget_check', 'campaign_budget_minor IS NULL OR campaign_budget_minor >= 0');
        db_check('payments', 'payment_discount_check', 'discount_minor >= 0 AND discount_minor <= total_minor');
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_redemptions');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn('discount_minor');
        });

        Schema::table('promotional_offers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('category_id');
            $table->dropColumn([
                'applies_to_service',
                'first_purchase_only',
                'minimum_quantity',
                'combinable',
                'campaign_budget_minor',
                'customer_group',
                'metadata',
            ]);
        });
    }
};
