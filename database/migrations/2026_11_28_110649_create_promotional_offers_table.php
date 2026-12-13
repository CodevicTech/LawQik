<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotional_offers', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('code', 40)->unique();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('discount_type', 20);
            $table->integer('discount_value');
            $table->integer('max_discount_minor')->nullable();
            $table->integer('min_order_minor')->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->default(1);
            $table->unsignedInteger('used_count')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotional_offers');
    }
};
