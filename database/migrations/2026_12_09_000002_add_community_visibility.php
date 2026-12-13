<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->timestamp('hidden_at')->nullable();
            $table->string('demo_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropUnique(['demo_key']);
            $table->dropColumn(['hidden_at', 'demo_key']);
        });
    }
};
