<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lawyer_profiles', function (Blueprint $table): void {
            $table->string('high_court')->nullable()->index();
            $table->foreignId('court_district_id')->nullable()->constrained('districts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lawyer_profiles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('court_district_id');
            $table->dropColumn('high_court');
        });
    }
};
