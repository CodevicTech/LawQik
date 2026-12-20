<?php

declare(strict_types=1);

use App\Models\ExpertiseSubcategory;
use Database\Seeders\BusinessServiceSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Fresh installations create expertise and services together in DatabaseSeeder.
        if (ExpertiseSubcategory::query()->exists()) {
            (new BusinessServiceSeeder)->run();
        }
    }

    public function down(): void
    {
        // Preserve admin edits and references from existing orders.
    }
};
