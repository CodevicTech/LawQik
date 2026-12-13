<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('consultation_id')->unique()->constrained('consultations')->restrictOnDelete();
            $table->foreignId('opened_by')->constrained('users')->restrictOnDelete();
            $table->text('reason');
            $table->string('status', 20)->default('open');
            $table->jsonb('resolution')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('disputes', 'dispute_status_check', "status IN ('open','investigating','resolved','rejected')");
            db_index('disputes', ['status', 'created_at DESC']);
        });

        Schema::create('tickets', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('dispute_id')->nullable()->constrained('disputes')->nullOnDelete();
            $table->string('subject', 200);
            $table->string('category', 80);
            $table->string('status', 20)->default('open');
            $table->string('priority', 20)->default('normal');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('tickets', 'ticket_status_check', "status IN ('open','pending','resolved','closed')");
            db_check('tickets', 'ticket_priority_check', "priority IN ('low','normal','high','urgent')");
            db_index('tickets', ['user_id', 'created_at DESC']);
            $table->index(['status', 'priority']);
        });

        Schema::create('ticket_messages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->foreignId('attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->boolean('is_internal')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            db_index('ticket_messages', ['ticket_id', 'created_at DESC']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('event_type', 100);
            $table->string('title', 180);
            $table->text('body');
            $table->jsonb('data')->default('{}');
            $table->string('status', 20)->default('queued');
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            db_check('notifications', 'notification_channel_check', "channel IN ('push','sms','email','in_app')");
            db_check('notifications', 'notification_status_check', "status IN ('queued','sent','failed','read')");
            db_index('notifications', ['user_id', 'created_at DESC']);
            $table->index(['status', 'channel']);
        });

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event_type', 100);
            $table->string('channel', 20);
            $table->boolean('is_enabled')->default(true);
            $table->timestampTz('updated_at')->useCurrent()->useCurrentOnUpdate();
            $table->primary(['user_id', 'event_type', 'channel']);

            db_check('notification_preferences', 'notification_preference_channel_check', "channel IN ('push','sms','email','in_app')");
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('ticket_messages');
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('disputes');
    }
};
