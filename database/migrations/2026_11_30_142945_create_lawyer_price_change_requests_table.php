<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lawyer_price_change_requests', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->foreignId('consultation_type_id')->constrained('consultation_types')->restrictOnDelete();
            $table->smallInteger('duration_minutes');
            $table->bigInteger('current_amount_minor')->nullable();
            $table->bigInteger('requested_amount_minor');
            $table->char('currency', 3)->default('INR');
            $table->string('status', 20)->default('requested');
            $table->text('lawyer_notes')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('lawyer_price_change_requests', 'lawyer_price_request_duration_check', 'duration_minutes IN (15, 30, 45)');
            db_check('lawyer_price_change_requests', 'lawyer_price_request_amount_check', 'requested_amount_minor > 0');
            db_check('lawyer_price_change_requests', 'lawyer_price_request_status_check', "status IN ('requested','approved','rejected')");
            db_index('lawyer_price_change_requests', ['lawyer_profile_id', 'status'], 'lawyer_price_request_profile_status_index');
            db_index('lawyer_price_change_requests', ['status', 'created_at DESC'], 'lawyer_price_request_status_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('lawyer_price_change_requests');
    }
};
