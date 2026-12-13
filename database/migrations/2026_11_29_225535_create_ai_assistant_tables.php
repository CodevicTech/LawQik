<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_sources', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('title', 200);
            $table->string('url', 500);
            $table->text('description')->nullable();
            $table->char('language', 2)->default('en');
            $table->string('citation', 150)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('legal_sources', 'legal_source_url_check', "url LIKE 'https://%'");
            db_index('legal_sources', ['is_active', 'language', 'sort_order'], 'legal_source_active_index');
        });

        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->char('language', 2)->default('en');
            $table->string('title', 200)->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('followup_limit')->default(2);
            $table->unsignedInteger('message_count')->default(0);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('ai_conversations', 'ai_conversation_language_check', "language IN ('en','hi')");
            db_check('ai_conversations', 'ai_conversation_status_check', "status IN ('active','closed')");
            db_check('ai_conversations', 'ai_conversation_followup_check', 'followup_limit IN (2,3) AND message_count >= 0');
            db_index('ai_conversations', ['user_id', 'created_at DESC'], 'ai_conversation_user_index');
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('conversation_id')->constrained('ai_conversations')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 12);
            $table->text('body');
            $table->jsonb('sources')->default('[]');
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();

            db_check('ai_messages', 'ai_message_role_check', "role IN ('user','assistant')");
            db_index('ai_messages', ['conversation_id', 'id'], 'ai_message_conversation_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('legal_sources');
    }
};
