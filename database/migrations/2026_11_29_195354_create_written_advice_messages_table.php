<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('written_advice_messages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('written_advice_order_id')->constrained('written_advice_orders')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_role', 20);
            $table->string('kind', 20);
            $table->text('body')->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->boolean('is_read')->default(false);
            $table->timestampTz('created_at')->useCurrent();

            db_check('written_advice_messages', 'written_advice_message_sender_check', "sender_role IN ('customer','lawyer','system','admin')");
            db_check('written_advice_messages', 'written_advice_message_kind_check', "kind IN ('question','follow_up','answer','deliverable','system')");
            db_check('written_advice_messages', 'written_advice_message_content_check', '(body IS NOT NULL AND length(btrim(body)) > 0) OR attachment_id IS NOT NULL');
            db_index('written_advice_messages', ['written_advice_order_id', 'created_at DESC'], 'written_advice_message_order_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('written_advice_messages');
    }
};
