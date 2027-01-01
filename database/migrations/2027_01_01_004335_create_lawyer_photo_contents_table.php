<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lawyer_photo_contents', function (Blueprint $table): void {
            $table->foreignId('attachment_id')->primary()->constrained('attachments')->cascadeOnDelete();
            $table->longText('image_base64');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lawyer_photo_contents');
    }
};
