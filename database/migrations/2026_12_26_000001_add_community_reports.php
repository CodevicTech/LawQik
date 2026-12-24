<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('community_responses', function (Blueprint $table) {
            $table->timestampTz('hidden_at')->nullable();
        });
        foreach ([
            ['website_hero', 'Legal help is one step away.', 'advocate-video-consult.jpg', null, 'Ask a question for free, day or night. For private advice, book a chat, voice call or video call with a lawyer.'],
            ['home', 'Legal help, instantly', 'legal-help-instantly.png', 'lawqik://consult', null],
            ['home', 'Document review', 'document-review-slide.png', 'lawqik://review', null],
            ['home', 'Ask a free question', 'free-question-slide.png', 'lawqik://ask', null],
        ] as $index => [$placement, $title, $file, $link, $subtitle]) {
            $defaults[$placement][] = [
                'placement' => $placement, 'title' => $title, 'subtitle' => $subtitle,
                'image_url' => '/assets/img/'.$file, 'link_url' => $link, 'sort_order' => $index + 10,
            ];
        }
        foreach ($defaults as $placement => $rows) {
            if (! DB::table('homepage_banners')->where('placement', $placement)->exists()) {
                DB::table('homepage_banners')->insert($rows);
            }
        }
        Schema::create('community_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('community_posts')->cascadeOnDelete();
            $table->unsignedBigInteger('answer_id')->default(0);
            $table->foreignId('reporter_id')->constrained('users');
            $table->string('reason', 40);
            $table->timestampTz('created_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users');
            $table->unique(['post_id','answer_id','reporter_id']);
            $table->index(['resolved_at','post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_reports');
        Schema::table('community_responses', fn (Blueprint $table) => $table->dropColumn('hidden_at'));
    }
};
