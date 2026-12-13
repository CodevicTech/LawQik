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
        Schema::create('countries', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name', 100)->unique();
            $table->char('iso_code', 2)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
        });

        Schema::create('states', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 20);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->unique(['country_id', 'code']);
            $table->unique(['country_id', 'name']);
        });

        Schema::create('districts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 20);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->unique(['state_id', 'code']);
            $table->unique(['state_id', 'name']);
        });

        Schema::create('cities', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->string('name', 120);
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->unique(['district_id', 'name']);
            $table->index(['state_id', 'district_id']);
        });

        DB::statement('CREATE INDEX cities_name_trgm_index ON cities USING gin (name gin_trgm_ops)');

        Schema::create('languages', function (Blueprint $table): void {
            $table->char('code', 2)->primary();
            $table->string('name', 80)->unique();
            $table->boolean('is_active')->default(true);
        });

        Schema::table('customer_profiles', function (Blueprint $table): void {
            $table->foreign('preferred_state_id')->references('id')->on('states')->nullOnDelete();
            $table->foreign('preferred_city_id')->references('id')->on('cities')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_profiles', function (Blueprint $table): void {
            $table->dropForeign(['preferred_state_id']);
            $table->dropForeign(['preferred_city_id']);
        });
        Schema::dropIfExists('languages');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('states');
        Schema::dropIfExists('countries');
    }
};
