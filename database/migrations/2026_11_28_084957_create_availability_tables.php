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
        Schema::create('lawyer_availabilities', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->smallInteger('day_of_week');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('timezone', 64)->default('UTC');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->unique(['lawyer_profile_id', 'day_of_week', 'start_time', 'end_time']);
            db_check('lawyer_availabilities', 'availability_day_check', 'day_of_week BETWEEN 0 AND 6');
            db_check('lawyer_availabilities', 'availability_time_check', 'end_time > start_time');
        });

        Schema::create('lawyer_availability_overrides', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->date('date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_blocked')->default(true);
            $table->string('reason', 200)->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->index(['lawyer_profile_id', 'date']);
        });

        DB::statement('ALTER TABLE lawyer_availability_overrides ADD CONSTRAINT lawyer_availability_overrides_time_check CHECK ((start_time IS NULL AND end_time IS NULL) OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time))');
        DB::statement("ALTER TABLE lawyer_availability_overrides ADD CONSTRAINT lawyer_availability_overrides_no_overlap EXCLUDE USING gist (lawyer_profile_id WITH =, daterange(date, date + 1, '[)') WITH &&, int8range(extract(epoch from coalesce(start_time, '00:00'::time))::bigint, extract(epoch from coalesce(end_time, '24:00'::time))::bigint, '[)') WITH &&)");

        Schema::create('lawyer_presence', function (Blueprint $table): void {
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete()->primary();
            $table->string('status', 20)->default('offline');
            $table->smallInteger('current_load')->default(0);
            $table->smallInteger('max_concurrent')->default(1);
            $table->string('socket_id', 255)->nullable();
            $table->boolean('auto_assign_enabled')->default(true);
            $table->timestampTz('last_seen_at')->nullable();
            $table->integer('version')->default(0);
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('lawyer_presence', 'lawyer_presence_status_check', "status IN ('online','busy','away','offline')");
            db_check('lawyer_presence', 'lawyer_presence_load_check', 'current_load >= 0 AND current_load <= max_concurrent');
            db_check('lawyer_presence', 'lawyer_presence_max_check', 'max_concurrent BETWEEN 1 AND 10');
        });

        Schema::create('lawyer_busy_slots', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->bigInteger('consultation_id')->nullable();
            $table->string('reason', 20)->default('consultation');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->index(['lawyer_profile_id', 'consultation_id']);
        });

        DB::statement('ALTER TABLE lawyer_busy_slots ADD COLUMN during tstzrange NOT NULL');
        DB::statement("ALTER TABLE lawyer_busy_slots ADD CONSTRAINT lawyer_busy_slots_reason_check CHECK (reason IN ('consultation','break','leave'))");
        DB::statement('ALTER TABLE lawyer_busy_slots ADD CONSTRAINT lawyer_busy_slots_no_overlap EXCLUDE USING gist (lawyer_profile_id WITH =, during WITH &&) WHERE (reason <> \'break\' OR consultation_id IS NOT NULL)');
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('lawyer_busy_slots');
        Schema::dropIfExists('lawyer_presence');
        Schema::dropIfExists('lawyer_availability_overrides');
        Schema::dropIfExists('lawyer_availabilities');
    }
};
