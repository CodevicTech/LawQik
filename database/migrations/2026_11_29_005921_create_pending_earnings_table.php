<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_earnings', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->foreignId('consultation_id')->nullable()->unique()->constrained('consultations')->restrictOnDelete();
            $table->char('currency', 3);
            $table->bigInteger('gross_minor')->default(0);
            $table->bigInteger('commission_minor')->default(0);
            $table->bigInteger('gateway_fee_minor')->default(0);
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('net_minor');
            $table->string('status', 20)->default('pending');
            $table->timestampTz('available_at');
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent()->useCurrentOnUpdate();

            db_check('pending_earnings', 'pending_earnings_amounts_check', 'net_minor >= 0 AND gross_minor >= 0');
            db_check('pending_earnings', 'pending_earnings_status_check', "status IN ('pending','settled','held')");
            db_index('pending_earnings', ['lawyer_profile_id', 'status', 'available_at'], 'pending_earnings_settlement_index');
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_earnings');
    }
};
