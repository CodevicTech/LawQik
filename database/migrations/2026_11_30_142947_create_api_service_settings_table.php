<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_service_settings', function (Blueprint $table): void {
            $table->string('key', 120)->primary();
            $table->string('group', 40);
            $table->string('label', 120);
            $table->jsonb('value')->nullable();
            $table->text('secret_enc')->nullable();
            $table->boolean('is_secret')->default(false);
            $table->boolean('is_public')->default(false);
            $table->text('description')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('updated_at')->useCurrent();

            db_check('api_service_settings', 'api_service_setting_group_check', "\"group\" IN ('smtp','ai','object_cloud','push','google_auth','payments','other')");
            db_index('api_service_settings', ['"group"', 'key'], 'api_service_setting_group_index');
        });

        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('api_service_settings');
    }
};
