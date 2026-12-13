<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lawyer_profiles', function (Blueprint $table): void {
            $table->jsonb('consultation_modes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lawyer_profiles', function (Blueprint $table): void {
            $table->dropColumn('consultation_modes');
        });
    }
};
