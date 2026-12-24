<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        \Illuminate\Support\Facades\Schema::create('operating_expenses', function ($table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->date('spent_on')->index();
            $table->string('description', 150);
            $table->unsignedBigInteger('amount_minor');
            $table->foreignId('entered_by')->constrained('users');
            $table->timestampTz('created_at');
            $table->timestampTz('voided_at')->nullable();
        });
        DB::table('permissions')->insertOrIgnore(['name'=>'community.moderate','group'=>'community',
            'guard_name'=>'web','description'=>'Review reports and moderate questions, answers and reviews']);
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('operating_expenses');
        DB::table('permissions')->where('name','community.moderate')->delete();
    }
};
