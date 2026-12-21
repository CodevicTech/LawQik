<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lawyer_service_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lawyer_profile_id')->constrained()->cascadeOnDelete();
            $table->string('service_key');
            $table->string('status')->default('pending')->index();
            $table->text('reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['lawyer_profile_id', 'service_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lawyer_service_requests');
    }
};
