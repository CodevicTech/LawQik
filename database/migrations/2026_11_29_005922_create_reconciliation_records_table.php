<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_records', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->date('period');
            $table->string('provider', 50);
            $table->integer('expected_count')->default(0);
            $table->integer('actual_count')->default(0);
            $table->bigInteger('expected_amount_minor')->default(0);
            $table->bigInteger('actual_amount_minor')->default(0);
            $table->jsonb('discrepancies')->default('[]');
            $table->boolean('has_discrepancy')->default(false);
            $table->timestampTz('checked_at')->useCurrent();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->unique(['period', 'provider'], 'reconciliation_period_provider_unique');
            db_check('reconciliation_records', 'reconciliation_counts_check', 'expected_count >= 0 AND actual_count >= 0');
            db_check('reconciliation_records', 'reconciliation_amounts_check', 'expected_amount_minor >= 0 AND actual_amount_minor >= 0');
            db_index('reconciliation_records', ['has_discrepancy', 'period'], 'reconciliation_discrepancy_index');
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_records');
    }
};
