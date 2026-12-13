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
        Schema::create('consultation_types', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('code', 20)->unique();
            $table->string('name', 80);
            $table->text('description')->nullable();
            $table->smallInteger('default_duration_minutes');
            $table->string('billing_mode', 20);
            $table->smallInteger('initial_minutes');
            $table->smallInteger('increment_minutes')->default(1);
            $table->smallInteger('grace_minutes')->default(2);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->jsonb('metadata')->default('{}');

            db_check('consultation_types', 'consultation_type_code_check', "code IN ('chat','voice','video')");
            db_check('consultation_types', 'consultation_billing_mode_check', "billing_mode IN ('fixed_block','per_minute')");
        });

        Schema::create('price_rules', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('scope_type', 20);
            $table->bigInteger('scope_id')->nullable();
            $table->foreignId('consultation_type_id')->constrained('consultation_types')->restrictOnDelete();
            $table->smallInteger('duration_minutes');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->timestampTz('effective_from');
            $table->timestampTz('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('price_rules', 'price_scope_check', "scope_type IN ('global','category','subcategory','lawyer')");
            db_check('price_rules', 'price_amount_check', 'amount_minor >= 0');
            db_check('price_rules', 'price_duration_check', 'duration_minutes > 0');
            db_check('price_rules', 'price_effective_check', 'effective_to IS NULL OR effective_to > effective_from');
            $table->index(['scope_type', 'scope_id', 'consultation_type_id', 'is_active'], 'price_lookup_index');
        });

        DB::statement("ALTER TABLE price_rules ADD CONSTRAINT price_rules_no_overlap EXCLUDE USING gist (scope_type WITH =, coalesce(scope_id, 0) WITH =, consultation_type_id WITH =, duration_minutes WITH =, tstzrange(effective_from, coalesce(effective_to, 'infinity'::timestamptz), '[)') WITH &&) WHERE (is_active)");

        Schema::create('commission_rules', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('scope_type', 20);
            $table->bigInteger('scope_id')->nullable();
            $table->integer('rate_bps');
            $table->bigInteger('fixed_minor')->default(0);
            $table->bigInteger('cap_minor')->nullable();
            $table->char('currency', 3)->default('INR');
            $table->timestampTz('effective_from');
            $table->timestampTz('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('commission_rules', 'commission_scope_check', "scope_type IN ('global','category','subcategory','lawyer')");
            db_check('commission_rules', 'commission_rate_check', 'rate_bps BETWEEN 0 AND 10000');
            db_check('commission_rules', 'commission_fixed_check', 'fixed_minor >= 0');
            db_check('commission_rules', 'commission_effective_check', 'effective_to IS NULL OR effective_to > effective_from');
        });

        DB::statement("ALTER TABLE commission_rules ADD CONSTRAINT commission_rules_no_overlap EXCLUDE USING gist (scope_type WITH =, coalesce(scope_id, 0) WITH =, tstzrange(effective_from, coalesce(effective_to, 'infinity'::timestamptz), '[)') WITH &&) WHERE (is_active)");

        Schema::create('tax_rules', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('scope_type', 20);
            $table->bigInteger('scope_id')->nullable();
            $table->string('tax_code', 40);
            $table->integer('rate_bps');
            $table->timestampTz('effective_from');
            $table->timestampTz('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('tax_rules', 'tax_scope_check', "scope_type IN ('global','state','category','subcategory')");
            db_check('tax_rules', 'tax_rate_check', 'rate_bps BETWEEN 0 AND 10000');
            db_check('tax_rules', 'tax_effective_check', 'effective_to IS NULL OR effective_to > effective_from');
        });

        DB::statement("ALTER TABLE tax_rules ADD CONSTRAINT tax_rules_no_overlap EXCLUDE USING gist (scope_type WITH =, coalesce(scope_id, 0) WITH =, tax_code WITH =, tstzrange(effective_from, coalesce(effective_to, 'infinity'::timestamptz), '[)') WITH &&) WHERE (is_active)");

        Schema::create('cancellation_policies', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('scope_type', 30);
            $table->bigInteger('scope_id')->nullable();
            $table->integer('hours_before');
            $table->integer('refund_rate_bps');
            $table->bigInteger('fee_minor')->default(0);
            $table->char('currency', 3)->default('INR');
            $table->timestampTz('effective_from');
            $table->timestampTz('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('cancellation_policies', 'cancellation_scope_check', "scope_type IN ('global','category','subcategory','consultation_type')");
            db_check('cancellation_policies', 'cancellation_hours_check', 'hours_before >= 0');
            db_check('cancellation_policies', 'cancellation_refund_check', 'refund_rate_bps BETWEEN 0 AND 10000');
            db_check('cancellation_policies', 'cancellation_effective_check', 'effective_to IS NULL OR effective_to > effective_from');
        });

        DB::statement("ALTER TABLE cancellation_policies ADD CONSTRAINT cancellation_policies_no_overlap EXCLUDE USING gist (scope_type WITH =, coalesce(scope_id, 0) WITH =, hours_before WITH =, tstzrange(effective_from, coalesce(effective_to, 'infinity'::timestamptz), '[)') WITH &&) WHERE (is_active)");

        Schema::create('price_quotes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('consultation_type_id')->constrained('consultation_types')->restrictOnDelete();
            $table->foreignId('subcategory_id')->constrained('expertise_subcategories')->restrictOnDelete();
            $table->smallInteger('duration_minutes');
            $table->bigInteger('base_minor');
            $table->bigInteger('tax_minor');
            $table->bigInteger('total_minor');
            $table->char('currency', 3);
            $table->jsonb('price_snapshot');
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at')->useCurrent();
            db_index('price_quotes', ['customer_id', 'created_at DESC']);
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('price_quotes');
        Schema::dropIfExists('cancellation_policies');
        Schema::dropIfExists('tax_rules');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('price_rules');
        Schema::dropIfExists('consultation_types');
    }
};
