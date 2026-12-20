<?php

declare(strict_types=1);

use Database\Seeders\DocumentDraftingServiceSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new DocumentDraftingServiceSeeder)->run();
    }

    public function down(): void
    {
        // Keep existing lawyer settings, bookings, and price edits.
    }
};
