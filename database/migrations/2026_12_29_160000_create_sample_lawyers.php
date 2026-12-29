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
        // Examples have no account, verification status, presence or booking identifier.
        Schema::create('sample_lawyers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('practice');
            $table->string('city');
        });
        DB::table('sample_lawyers')->insert([
            ['name' => 'Ananya Menon', 'practice' => 'Property disputes', 'city' => 'Kochi'],
            ['name' => 'Rohan Sethi', 'practice' => 'Civil matters', 'city' => 'Delhi'],
            ['name' => 'Nisha Kulkarni', 'practice' => 'Family law', 'city' => 'Pune'],
            ['name' => 'Kabir Das', 'practice' => 'Bail and criminal law', 'city' => 'Kolkata'],
            ['name' => 'Priya Raman', 'practice' => 'Consumer disputes', 'city' => 'Chennai'],
            ['name' => 'Imran Shah', 'practice' => 'Employment law', 'city' => 'Hyderabad'],
            ['name' => 'Kavya Shetty', 'practice' => 'Technology law', 'city' => 'Bengaluru'],
            ['name' => 'Aditya Patel', 'practice' => 'Taxation', 'city' => 'Ahmedabad'],
            ['name' => 'Simran Gill', 'practice' => 'Tenancy disputes', 'city' => 'Chandigarh'],
            ['name' => 'Aman Verma', 'practice' => 'Succession and wills', 'city' => 'Lucknow'],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_lawyers');
    }
};
