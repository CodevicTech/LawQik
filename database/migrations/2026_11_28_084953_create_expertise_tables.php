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
        Schema::create('expertise_categories', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->text('description')->nullable();
            $table->string('icon_path', 255)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();
        });

        Schema::create('expertise_subcategories', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('category_id')->constrained('expertise_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('slug', 140);
            $table->text('description')->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();
            $table->unique(['category_id', 'slug']);
            $table->index(['category_id', 'is_active', 'sort_order']);
        });

        DB::statement('CREATE INDEX expertise_subcategories_name_trgm_index ON expertise_subcategories USING gin (name gin_trgm_ops)');
    }

    public function down(): void
    {
        Schema::dropIfExists('expertise_subcategories');
        Schema::dropIfExists('expertise_categories');
    }
};
