<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_STATUSES = "'pending_payment','awaiting_assignment','offer_sent','waiting_customer_decision','accepted','active','completed','cancelled','expired','disputed','refunded'";

    private const NEW_STATUSES = "'pending_payment','awaiting_assignment','offer_sent','waiting_customer_decision','accepted','active','completed','cancelled','expired','disputed','refunded','assignment_failed'";

    public function up(): void
    {
        DB::statement('ALTER TABLE consultations DROP CONSTRAINT IF EXISTS consultation_status_check');
        DB::statement('ALTER TABLE consultations ADD CONSTRAINT consultation_status_check CHECK (status IN ('.self::NEW_STATUSES.'))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE consultations DROP CONSTRAINT IF EXISTS consultation_status_check');
        DB::statement('ALTER TABLE consultations ADD CONSTRAINT consultation_status_check CHECK (status IN ('.self::OLD_STATUSES.'))');
    }
};
