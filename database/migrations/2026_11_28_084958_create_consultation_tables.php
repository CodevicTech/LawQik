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
        Schema::create('consultations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('lawyer_profile_id')->nullable()->constrained('lawyer_profiles')->restrictOnDelete();
            $table->foreignId('consultation_type_id')->constrained('consultation_types')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('expertise_categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->constrained('expertise_subcategories')->restrictOnDelete();
            $table->string('mode', 20);
            $table->string('status', 40);
            $table->smallInteger('priority')->default(0);
            $table->timestampTz('requested_at')->useCurrent();
            $table->timestampTz('scheduled_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->smallInteger('expected_duration_minutes');
            $table->smallInteger('billed_minutes')->default(0);
            $table->smallInteger('actual_duration_minutes')->nullable();
            $table->jsonb('price_snapshot');
            $table->jsonb('tax_snapshot')->default('{}');
            $table->jsonb('commission_snapshot')->default('{}');
            $table->bigInteger('total_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('platform_commission_minor')->default(0);
            $table->bigInteger('lawyer_payout_minor')->default(0);
            $table->char('currency', 3);
            $table->smallInteger('assignment_attempts')->default(0);
            $table->string('wait_requested_by', 20)->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();

            db_check('consultations', 'consultation_mode_check', "mode IN ('appointment','instant')");
            db_check('consultations', 'consultation_status_check', "status IN ('pending_payment','awaiting_assignment','offer_sent','waiting_customer_decision','accepted','active','completed','cancelled','expired','disputed','refunded')");
            db_check('consultations', 'consultation_instant_schedule_check', "mode = 'appointment' OR scheduled_at IS NULL");
            db_check('consultations', 'consultation_end_check', 'ended_at IS NULL OR started_at IS NULL OR ended_at >= started_at');
            db_index('consultations', ['customer_id', 'created_at DESC'], 'consultation_customer_index');
            db_index('consultations', ['lawyer_profile_id', 'scheduled_at DESC'], 'consultation_lawyer_schedule_index');
            db_index('consultations', ['subcategory_id', 'status', 'requested_at DESC'], 'consultation_subcategory_index');
        });

        DB::statement("CREATE INDEX consultation_open_offers_index ON consultations (status, expires_at) WHERE status IN ('awaiting_assignment','offer_sent','waiting_customer_decision')");

        Schema::table('lawyer_busy_slots', function (Blueprint $table): void {
            $table->foreign('consultation_id')->references('id')->on('consultations')->restrictOnDelete();
        });

        Schema::create('consultation_offers', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->smallInteger('attempt_no');
            $table->string('status', 30);
            $table->decimal('score', 7, 2)->nullable();
            $table->timestampTz('offered_at')->useCurrent();
            $table->timestampTz('expires_at');
            $table->timestampTz('responded_at')->nullable();
            $table->text('response_note')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('consultation_offers', 'offer_status_check', "status IN ('offered','accepted','rejected','wait_requested','expired','skipped','cancelled')");
            $table->unique(['consultation_id', 'lawyer_profile_id', 'attempt_no']);
            $table->index(['status', 'expires_at'], 'offer_expiry_index');
            db_index('consultation_offers', ['lawyer_profile_id', 'status', 'offered_at DESC'], 'offer_lawyer_index');
        });

        DB::statement('CREATE UNIQUE INDEX consultation_single_accepted_offer ON consultation_offers (consultation_id) WHERE status = \'accepted\'');

        Schema::create('consultation_excluded_lawyers', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->string('reason', 20);
            $table->timestampTz('excluded_until')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['consultation_id', 'lawyer_profile_id']);

            db_check('consultation_excluded_lawyers', 'exclusion_reason_check', "reason IN ('rejected','wait_skipped','timeout','blocked','manual')");
        });

        Schema::create('consultation_wait_requests', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('offer_id')->unique()->constrained('consultation_offers')->cascadeOnDelete();
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->timestampTz('requested_at')->useCurrent();
            $table->timestampTz('decision_deadline_at');
            $table->string('customer_decision', 20)->default('pending');
            $table->timestampTz('decided_at')->nullable();
            $table->text('notes')->nullable();

            db_check('consultation_wait_requests', 'wait_decision_check', "customer_decision IN ('pending','wait','auto_assign','expired')");
        });

        Schema::create('consultation_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->string('actor_type', 20);
            $table->bigInteger('actor_id')->nullable();
            $table->string('event_type', 80);
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->nullable();
            $table->jsonb('payload')->default('{}');
            $table->timestampTz('created_at')->useCurrent();
            db_index('consultation_events', ['consultation_id', 'created_at DESC']);
        });

        Schema::create('consultation_messages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->string('sender_type', 20);
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->boolean('is_read')->default(false);
            $table->timestampTz('sent_at')->useCurrent();
            $table->timestampTz('edited_at')->nullable();
            $table->timestampTz('deleted_at', 3)->nullable();

            db_check('consultation_messages', 'message_sender_check', "sender_type IN ('customer','lawyer','system','admin')");
            db_check('consultation_messages', 'message_content_check', 'body IS NOT NULL OR attachment_id IS NOT NULL');
            db_index('consultation_messages', ['consultation_id', 'sent_at DESC'], 'message_consultation_index');
        });

        Schema::create('call_sessions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->smallInteger('attempt_no')->default(1);
            $table->string('provider', 30)->default('webrtc');
            $table->string('room_name', 120)->unique();
            $table->string('status', 20);
            $table->boolean('recording_enabled')->default(false);
            $table->foreignId('recording_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->jsonb('ice_servers_snapshot')->default('[]');
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('connected_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->unique(['consultation_id', 'attempt_no']);

            db_check('call_sessions', 'call_status_check', "status IN ('ringing','connected','ended','failed','missed')");
        });

        Schema::create('call_participants', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('call_session_id')->constrained('call_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 20);
            $table->timestampTz('joined_at')->nullable();
            $table->timestampTz('left_at')->nullable();
            $table->string('connection_quality', 20)->nullable();
            $table->timestampTz('recording_consented_at')->nullable();
            $table->unique(['call_session_id', 'user_id']);

            db_check('call_participants', 'call_participant_role_check', "role IN ('customer','lawyer')");
        });

        Schema::create('consultation_notes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->text('note');
            $table->boolean('is_private')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();
        });

        Schema::create('consultation_reviews', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->unique()->constrained('consultations')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->smallInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('moderated_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('consultation_reviews', 'review_rating_check', 'rating BETWEEN 1 AND 5');
            db_check('consultation_reviews', 'review_status_check', "status IN ('pending','published','hidden')");
        });

        Schema::create('consultation_cancellations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->unique()->constrained('consultations')->restrictOnDelete();
            $table->string('actor_type', 20);
            $table->bigInteger('actor_id')->nullable();
            $table->string('reason_code', 80);
            $table->text('reason_text')->nullable();
            $table->bigInteger('fee_minor')->default(0);
            $table->bigInteger('refund_minor')->default(0);
            $table->char('currency', 3);
            $table->timestampTz('created_at')->useCurrent();
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::table('lawyer_busy_slots', function (Blueprint $table): void {
            $table->dropForeign(['consultation_id']);
        });
        Schema::dropIfExists('consultation_cancellations');
        Schema::dropIfExists('consultation_reviews');
        Schema::dropIfExists('consultation_notes');
        Schema::dropIfExists('call_participants');
        Schema::dropIfExists('call_sessions');
        Schema::dropIfExists('consultation_messages');
        Schema::dropIfExists('consultation_events');
        Schema::dropIfExists('consultation_wait_requests');
        Schema::dropIfExists('consultation_excluded_lawyers');
        Schema::dropIfExists('consultation_offers');
        Schema::dropIfExists('consultations');
    }
};
