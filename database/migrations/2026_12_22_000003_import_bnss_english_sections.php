<?php

declare(strict_types=1);

use Database\Seeders\BnssEnglishSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new BnssEnglishSeeder)->run();
    }

    public function down(): void
    {
        // Preserve published sections, moderation choices, and bookmarks.
    }
};
