<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_orders', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->string('service_type', 40);
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('status', 30)->default('pending_payment');
            $table->bigInteger('amount_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('discount_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->bigInteger('platform_commission_minor')->default(0);
            $table->bigInteger('lawyer_payout_minor')->default(0);
            $table->char('currency', 3);
            $table->jsonb('price_snapshot')->default('{}');
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('service_orders', 'service_order_amount_check', 'amount_minor >= 0 AND tax_minor >= 0 AND discount_minor >= 0 AND total_minor >= 0');
            db_check('service_orders', 'service_order_commission_check', 'platform_commission_minor >= 0 AND lawyer_payout_minor >= 0');
            db_check('service_orders', 'service_order_status_check', "status IN ('pending_payment','paid','in_progress','delivered','completed','cancelled','refunded','payment_failed','chargeback')");
            db_index('service_orders', ['customer_id', 'created_at DESC'], 'service_order_customer_index');
            db_index('service_orders', ['status', 'created_at DESC'], 'service_order_status_index');
            db_index('service_orders', ['service_type', 'service_id'], 'service_order_subject_index');
        });

        Schema::create('service_order_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('service_order_id')->constrained('service_orders')->cascadeOnDelete();
            $table->string('event_type', 60);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->jsonb('payload')->default('{}');
            $table->timestampTz('created_at')->useCurrent();

            db_index('service_order_events', ['service_order_id', 'created_at DESC']);
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_consultation_id_foreign');
        DB::statement('ALTER TABLE payments ALTER COLUMN consultation_id DROP NOT NULL');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_consultation_id_foreign FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT');

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('service_order_id')->nullable()->after('consultation_id')->constrained('service_orders')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE refunds DROP CONSTRAINT IF EXISTS refunds_consultation_id_foreign');
        DB::statement('ALTER TABLE refunds ALTER COLUMN consultation_id DROP NOT NULL');
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_consultation_id_foreign FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT');

        Schema::table('refunds', function (Blueprint $table): void {
            $table->foreignId('service_order_id')->nullable()->after('consultation_id')->constrained('service_orders')->restrictOnDelete();
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreignId('service_order_id')->nullable()->after('consultation_id')->constrained('service_orders')->restrictOnDelete();
        });

        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->foreignId('service_order_id')->nullable()->after('consultation_id')->constrained('service_orders')->restrictOnDelete();
        });

        Schema::table('pending_earnings', function (Blueprint $table): void {
            $table->foreignId('service_order_id')->nullable()->after('consultation_id')->unique()->constrained('service_orders')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS disputes_consultation_id_unique');
        DB::statement('ALTER TABLE disputes ALTER COLUMN consultation_id DROP NOT NULL');
        DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_consultation_id_unique UNIQUE (consultation_id)');

        Schema::table('disputes', function (Blueprint $table): void {
            $table->foreignId('service_order_id')->nullable()->after('consultation_id')->unique()->constrained('service_orders')->restrictOnDelete();
        });

        db_index('payments', ['service_order_id', 'created_at DESC'], 'payment_service_order_index');
        db_index('refunds', ['service_order_id', 'created_at DESC'], 'refund_service_order_index');
        db_index('invoices', ['service_order_id', 'issued_at DESC'], 'invoice_service_order_index');
        db_index('ledger_entries', ['service_order_id'], 'ledger_service_order_index');
        db_check('payments', 'payment_subject_check', '((consultation_id IS NOT NULL)::int + (service_order_id IS NOT NULL)::int) = 1');
        db_check('refunds', 'refund_subject_check', 'NOT (consultation_id IS NOT NULL AND service_order_id IS NOT NULL)');
        db_check('invoices', 'invoice_subject_check', "invoice_type <> 'customer' OR ((consultation_id IS NOT NULL)::int + (service_order_id IS NOT NULL)::int) = 1");
        db_check('pending_earnings', 'pending_earning_subject_check', 'NOT (consultation_id IS NOT NULL AND service_order_id IS NOT NULL)');
        db_check('disputes', 'dispute_subject_check', 'NOT (consultation_id IS NOT NULL AND service_order_id IS NOT NULL)');

        apply_db_checks();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS dispute_subject_check');
        DB::statement('ALTER TABLE invoices DROP CONSTRAINT IF EXISTS invoice_subject_check');
        DB::statement('ALTER TABLE refunds DROP CONSTRAINT IF EXISTS refund_subject_check');
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payment_subject_check');

        Schema::table('disputes', function (Blueprint $table): void {
            $table->dropForeign(['service_order_id']);
            $table->dropUnique(['service_order_id']);
            $table->dropColumn('service_order_id');
        });

        DB::statement('ALTER TABLE disputes DROP CONSTRAINT IF EXISTS disputes_consultation_id_unique');
        DB::statement('DELETE FROM disputes WHERE consultation_id IS NULL');
        DB::statement('ALTER TABLE disputes ALTER COLUMN consultation_id SET NOT NULL');
        DB::statement('ALTER TABLE disputes ADD CONSTRAINT disputes_consultation_id_unique UNIQUE (consultation_id)');

        Schema::table('pending_earnings', function (Blueprint $table): void {
            $table->dropForeign(['service_order_id']);
            $table->dropUnique(['service_order_id']);
            $table->dropColumn('service_order_id');
        });

        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropForeign(['service_order_id']);
            $table->dropColumn('service_order_id');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['service_order_id']);
            $table->dropColumn('service_order_id');
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropForeign(['service_order_id']);
            $table->dropColumn('service_order_id');
        });

        DB::statement('ALTER TABLE refunds DROP CONSTRAINT IF EXISTS refunds_consultation_id_foreign');
        DB::statement('DELETE FROM refunds WHERE consultation_id IS NULL');
        DB::statement('ALTER TABLE refunds ALTER COLUMN consultation_id SET NOT NULL');
        DB::statement('ALTER TABLE refunds ADD CONSTRAINT refunds_consultation_id_foreign FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT');

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropForeign(['service_order_id']);
            $table->dropColumn('service_order_id');
        });

        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_consultation_id_foreign');
        DB::statement('DELETE FROM payments WHERE consultation_id IS NULL');
        DB::statement('ALTER TABLE payments ALTER COLUMN consultation_id SET NOT NULL');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_consultation_id_foreign FOREIGN KEY (consultation_id) REFERENCES consultations(id) ON DELETE RESTRICT');

        Schema::dropIfExists('service_order_events');
        Schema::dropIfExists('service_orders');
    }
};
