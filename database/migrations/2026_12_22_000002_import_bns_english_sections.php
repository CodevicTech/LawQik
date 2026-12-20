<?php

declare(strict_types=1);

use Database\Seeders\BnsEnglishSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new BnsEnglishSeeder)->run();
    }

    public function down(): void
    {
        // Keep published sections and any bookmarks or moderation decisions.
    }
};
