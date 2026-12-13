<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_packages', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('consultation_type_id')->constrained('consultation_types')->restrictOnDelete();
            $table->unsignedSmallInteger('duration_minutes');
            $table->bigInteger('price_minor');
            $table->char('currency', 3)->default('INR');
            $table->unsignedSmallInteger('followup_limit')->nullable();
            $table->boolean('includes_written_summary')->default(false);
            $table->foreignId('cancellation_policy_id')->nullable()->constrained('cancellation_policies')->nullOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('consultation_packages', 'consultation_package_duration_check', 'duration_minutes IN (15, 30, 45)');
            db_check('consultation_packages', 'consultation_package_price_check', 'price_minor >= 0');
            db_check('consultation_packages', 'consultation_package_followup_check', 'followup_limit IS NULL OR followup_limit IN (2, 3)');
            db_index('consultation_packages', ['is_active', 'sort_order'], 'consultation_package_active_index');
        });

        apply_db_checks();

        DB::statement('CREATE UNIQUE INDEX consultation_package_unique_index ON consultation_packages (consultation_type_id, duration_minutes)');

        $this->migratePerMinuteTypes();
        $this->backfillPackages();
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE consultation_types DROP CONSTRAINT IF EXISTS consultation_billing_mode_check');
        DB::statement("ALTER TABLE consultation_types ADD CONSTRAINT consultation_billing_mode_check CHECK (billing_mode IN ('fixed_block','per_minute'))");

        Schema::dropIfExists('consultation_packages');
    }

    private function migratePerMinuteTypes(): void
    {
        DB::statement('ALTER TABLE consultation_types DROP CONSTRAINT IF EXISTS consultation_billing_mode_check');

        DB::table('consultation_types')
            ->where('billing_mode', 'per_minute')
            ->update([
                'billing_mode' => 'fixed_block',
                'increment_minutes' => 15,
            ]);

        DB::statement("ALTER TABLE consultation_types ADD CONSTRAINT consultation_billing_mode_check CHECK (billing_mode = 'fixed_block')");
    }

    private function backfillPackages(): void
    {
        $typeIds = DB::table('consultation_types')->pluck('id');

        foreach ($typeIds as $typeId) {
            foreach ([15, 30, 45] as $duration) {
                $exists = DB::table('consultation_packages')
                    ->where('consultation_type_id', $typeId)
                    ->where('duration_minutes', $duration)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $rule = DB::table('price_rules')
                    ->where('consultation_type_id', $typeId)
                    ->where('is_active', true)
                    ->where('duration_minutes', $duration)
                    ->orderByRaw("CASE scope_type WHEN 'subcategory' THEN 0 WHEN 'category' THEN 1 ELSE 2 END")
                    ->first();

                if ($rule === null) {
                    $rule = DB::table('price_rules')
                        ->where('consultation_type_id', $typeId)
                        ->where('is_active', true)
                        ->orderBy('duration_minutes')
                        ->first();
                }

                if ($rule === null) {
                    continue;
                }

                $units = max(1, (int) ceil($duration / max(1, (int) $rule->duration_minutes)));

                DB::table('consultation_packages')->insert([
                    'public_id' => (string) Str::ulid(),
                    'consultation_type_id' => $typeId,
                    'duration_minutes' => $duration,
                    'price_minor' => (int) $rule->amount_minor * $units,
                    'currency' => (string) $rule->currency,
                    'followup_limit' => null,
                    'includes_written_summary' => false,
                    'cancellation_policy_id' => null,
                    'sort_order' => $duration,
                    'is_active' => true,
                    'metadata' => json_encode(['source' => 'legacy_price_rule_backfill']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }
};
