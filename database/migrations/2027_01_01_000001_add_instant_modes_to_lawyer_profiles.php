<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lawyer_profiles', fn (Blueprint $table) => $table->jsonb('instant_modes')->nullable());
    }

    public function down(): void
    {
        Schema::table('lawyer_profiles', fn (Blueprint $table) => $table->dropColumn('instant_modes'));
    }
};
