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
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->string('category', 40)->default('general');
            $table->text('cover_url')->nullable();
        });

        DB::table('community_posts')->where('section', 'news')
            ->where('demo_key', 'community-preview-2')->update(['category' => 'legal-awareness']);
    }

    public function down(): void
    {
        Schema::table('community_posts', function (Blueprint $table): void {
            $table->dropColumn(['category', 'cover_url']);
        });
    }
};
