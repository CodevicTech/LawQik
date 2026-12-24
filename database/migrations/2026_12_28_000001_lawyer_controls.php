<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lawyer_profiles', function (Blueprint $t) {
            $t->json('blocked_services')->nullable();
        });
        Schema::table('payout_accounts', function (Blueprint $t) {
            $t->unsignedBigInteger('replaces_id')->nullable();
            $t->string('review_status')->nullable();
            $t->string('review_reason', 500)->nullable();
            $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestampTz('reviewed_at')->nullable();
            $t->boolean('requested_default')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('payout_accounts', fn (Blueprint $t) => $t->dropColumn(['replaces_id', 'review_status', 'review_reason', 'reviewed_by', 'reviewed_at', 'requested_default']));
        Schema::table('lawyer_profiles', fn (Blueprint $t) => $t->dropColumn('blocked_services'));
    }
};
