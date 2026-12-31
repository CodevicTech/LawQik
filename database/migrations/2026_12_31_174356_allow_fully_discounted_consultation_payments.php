<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // total_minor is already net of the discount.
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payment_discount_check');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payment_discount_check CHECK (discount_minor >= 0 AND (discount_minor <= total_minor OR (consultation_id IS NOT NULL AND coupon_id IS NOT NULL)))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payment_discount_check');
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payment_discount_check CHECK (discount_minor >= 0 AND discount_minor <= total_minor) NOT VALID');
    }
};
