<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('lawyer_busy_slots')->whereIn('consultation_id', DB::table('consultations')
            ->whereIn('status', ['completed', 'cancelled', 'expired', 'refunded', 'assignment_failed'])
            ->select('id'))->delete();
    }

    public function down(): void
    {
        // Ended consultations do not need their reservations recreated.
    }
};
