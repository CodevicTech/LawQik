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
        foreach (['citext', 'pgcrypto', 'btree_gist', 'pg_trgm'] as $extension) {
            DB::statement(sprintf('CREATE EXTENSION IF NOT EXISTS "%s"', $extension));
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('account_type', 20);
            $table->string('name', 150);
            $table->string('email', 190)->nullable();
            $table->string('phone_e164', 20)->nullable();
            $table->string('password_hash', 255);
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('phone_verified_at')->nullable();
            $table->string('status', 20)->default('pending');
            $table->bigInteger('avatar_attachment_id')->nullable();
            $table->char('preferred_language', 2)->default('en');
            $table->string('timezone', 64)->default('UTC');
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampTz('last_active_at')->nullable();
            $table->smallInteger('failed_login_attempts')->default(0);
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();

            db_check('users', 'users_account_type_check', "account_type IN ('customer','lawyer','staff')");
            db_check('users', 'users_status_check', "status IN ('active','pending','suspended','banned')");
        });

        DB::statement('ALTER TABLE users ALTER COLUMN email TYPE citext USING email::citext');
        DB::statement('CREATE UNIQUE INDEX users_email_active_unique ON users (email) WHERE deleted_at IS NULL AND email IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX users_phone_active_unique ON users (phone_e164) WHERE deleted_at IS NULL AND phone_e164 IS NOT NULL');
        DB::statement('CREATE INDEX users_status_last_active_index ON users (status, last_active_at DESC)');
        DB::statement('CREATE INDEX users_name_trgm_index ON users USING gin (name gin_trgm_ops)');

        Schema::create('roles', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name', 80)->unique();
            $table->string('guard_name', 40)->default('api');
            $table->string('display_name', 120)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name', 120)->unique();
            $table->string('guard_name', 40)->default('api');
            $table->string('group', 60)->nullable();
            $table->text('description')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('user_roles', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('assigned_at')->useCurrent();
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('customer_profiles', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 20)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('preferred_state_id')->nullable();
            $table->foreignId('preferred_city_id')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();
        });

        Schema::create('otp_verifications', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('channel', 10);
            $table->string('destination', 200);
            $table->string('purpose', 40);
            $table->text('code_hash');
            $table->smallInteger('attempts')->default(0);
            $table->smallInteger('max_attempts')->default(5);
            $table->timestampTz('expires_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('otp_verifications', 'otp_channel_check', "channel IN ('sms','email')");
            $table->index(['destination', 'purpose', 'created_at'], 'otp_lookup_index');
        });

        Schema::create('attachments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('attachable_type', 120)->nullable();
            $table->bigInteger('attachable_id')->nullable();
            $table->string('purpose', 80);
            $table->text('disk_path');
            $table->string('original_file_name', 255);
            $table->string('mime_type', 120);
            $table->bigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->string('scan_status', 20)->default('pending');
            $table->timestampTz('scanned_at')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_private')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('deleted_at', 3)->nullable();

            db_check('attachments', 'attachments_scan_status_check', "scan_status IN ('pending','clean','infected')");
            $table->index(['attachable_type', 'attachable_id', 'purpose'], 'attachments_polymorphic_index');
            $table->index(['scan_status', 'created_at'], 'attachments_scan_index');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('avatar_attachment_id')->references('id')->on('attachments')->nullOnDelete();
        });

        Schema::create('device_tokens', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform', 10);
            $table->string('token', 255)->unique();
            $table->string('provider', 40)->default('fcm');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->index(['user_id', 'is_active']);
        });

        Schema::create('user_blocks', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['blocker_id', 'blocked_id']);
            db_check('user_blocks', 'user_blocks_no_self_check', 'blocker_id <> blocked_id');
        });

        Schema::create('consents', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('consent_type', 40);
            $table->string('version', 20);
            $table->timestampTz('accepted_at')->useCurrent();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->unique(['user_id', 'consent_type', 'version']);
        });

        Schema::create('idempotency_keys', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('key', 120);
            $table->string('endpoint', 200);
            $table->char('request_hash', 64);
            $table->smallInteger('response_status')->nullable();
            $table->jsonb('response_body')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('expires_at');
            $table->primary(['user_id', 'key']);
            $table->index('expires_at');
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('actor_type', 40);
            $table->bigInteger('actor_id')->nullable();
            $table->string('action', 120);
            $table->string('subject_type', 120)->nullable();
            $table->bigInteger('subject_id')->nullable();
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            db_index('audit_logs', ['actor_type', 'actor_id', 'created_at DESC'], 'audit_actor_index');
            $table->index(['subject_type', 'subject_id'], 'audit_subject_index');
        });

        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('provider', 50);
            $table->string('event_id', 150);
            $table->string('event_type', 100);
            $table->jsonb('payload');
            $table->boolean('signature_valid')->default(false);
            $table->string('status', 20)->default('pending');
            $table->smallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestampTz('received_at')->useCurrent();
            $table->timestampTz('processed_at')->nullable();
            $table->unique(['provider', 'event_id']);
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->string('key', 120)->primary();
            $table->jsonb('value');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('updated_at')->useCurrent();
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('consents');
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('device_tokens');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['avatar_attachment_id']);
        });
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('customer_profiles');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('otp_verifications');
        Schema::dropIfExists('users');
    }
};
