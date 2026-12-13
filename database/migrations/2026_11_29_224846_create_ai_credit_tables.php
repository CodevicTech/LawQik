<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credit_packages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->unsignedInteger('credits');
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('INR');
            $table->unsignedInteger('validity_days')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('ai_credit_packages', 'ai_credit_package_amount_check', 'credits > 0 AND price_minor >= 0');
            db_index('ai_credit_packages', ['is_active', 'sort_order'], 'ai_credit_package_active_index');
        });

        Schema::create('customer_credit_accounts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->bigInteger('balance')->default(0);
            $table->bigInteger('lifetime_purchased')->default(0);
            $table->bigInteger('lifetime_granted')->default(0);
            $table->unsignedBigInteger('version')->default(0);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('customer_credit_accounts', 'customer_credit_account_balance_check', 'balance >= 0 AND lifetime_purchased >= 0 AND lifetime_granted >= 0');
        });

        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('account_id')->constrained('customer_credit_accounts')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 20);
            $table->bigInteger('credits');
            $table->bigInteger('balance_after');
            $table->string('reason', 150);
            $table->string('idempotency_key', 120)->nullable()->unique();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('service_order_id')->nullable()->constrained('service_orders')->nullOnDelete();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('credit_transactions', 'credit_transaction_amount_check', 'credits > 0 AND balance_after >= 0');
            db_check('credit_transactions', 'credit_transaction_type_check', "type IN ('purchase','grant','debit','refund','expiry')");
            db_index('credit_transactions', ['user_id', 'created_at DESC'], 'credit_transaction_user_index');
            db_index('credit_transactions', ['service_order_id'], 'credit_transaction_order_index');
        });

        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('request_id', 120)->nullable()->unique();
            $table->string('provider', 50);
            $table->string('model', 100)->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->bigInteger('cost_minor')->default(0);
            $table->string('status', 20);
            $table->unsignedInteger('latency_ms')->nullable();
            $table->text('error')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('ai_usage_logs', 'ai_usage_log_cost_check', 'cost_minor >= 0 AND prompt_tokens >= 0 AND completion_tokens >= 0');
            db_check('ai_usage_logs', 'ai_usage_log_status_check', "status IN ('success','failed','refused')");
            db_index('ai_usage_logs', ['user_id', 'created_at DESC'], 'ai_usage_log_user_index');
            db_index('ai_usage_logs', ['status', 'created_at DESC'], 'ai_usage_log_status_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('customer_credit_accounts');
        Schema::dropIfExists('ai_credit_packages');
    }
};
