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
        Schema::create('lawyer_profiles', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('display_name', 150);
            $table->string('slug', 170)->unique();
            $table->string('bar_registration_number', 80)->nullable()->unique();
            $table->string('bar_council', 150)->nullable();
            $table->smallInteger('enrollment_year')->nullable();
            $table->foreignId('practice_state_id')->nullable()->constrained('states')->nullOnDelete();
            $table->foreignId('practice_city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->smallInteger('experience_years')->default(0);
            $table->text('bio')->nullable();
            $table->string('verification_status', 30)->default('draft');
            $table->boolean('is_active')->default(false);
            $table->boolean('accepts_instant')->default(false);
            $table->decimal('average_rating', 3, 2)->default(0);
            $table->integer('total_consultations')->default(0);
            $table->decimal('acceptance_rate', 5, 2)->default(0);
            $table->integer('avg_response_seconds')->default(0);
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();

            db_check('lawyer_profiles', 'lawyer_verification_status_check', "verification_status IN ('draft','submitted','under_review','needs_correction','approved','rejected','suspended','revoked')");
            db_check('lawyer_profiles', 'lawyer_experience_check', 'experience_years BETWEEN 0 AND 60');
            $table->index(['verification_status', 'is_active', 'accepts_instant'], 'lawyer_instant_candidate_index');
            $table->index(['practice_state_id', 'practice_city_id'], 'lawyer_practice_location_index');
        });

        DB::statement("CREATE INDEX lawyer_profiles_search_index ON lawyer_profiles USING gin (to_tsvector('english', display_name || ' ' || coalesce(bio, '')))");
        DB::statement('CREATE INDEX lawyer_profiles_display_name_trgm_index ON lawyer_profiles USING gin (display_name gin_trgm_ops)');

        Schema::create('lawyer_expertise', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->foreignId('subcategory_id')->constrained('expertise_subcategories')->restrictOnDelete();
            $table->string('proficiency_level', 20)->default('intermediate');
            $table->smallInteger('experience_years')->default(0);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->unique(['lawyer_profile_id', 'subcategory_id']);

            db_check('lawyer_expertise', 'lawyer_expertise_proficiency_check', "proficiency_level IN ('basic','intermediate','advanced','expert')");
        });

        DB::statement('CREATE UNIQUE INDEX lawyer_expertise_primary_unique ON lawyer_expertise (lawyer_profile_id) WHERE is_primary = true');

        Schema::create('lawyer_languages', function (Blueprint $table): void {
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->char('language_code', 2)->constrained('languages')->restrictOnDelete();
            $table->string('proficiency', 20)->default('fluent');
            $table->primary(['lawyer_profile_id', 'language_code']);
            db_check('lawyer_languages', 'lawyer_language_proficiency_check', "proficiency IN ('basic','fluent','native')");
        });

        Schema::create('lawyer_service_areas', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->foreignId('state_id')->constrained('states')->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained('districts')->restrictOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestampTz('created_at', 3)->useCurrent();
        });

        DB::statement('CREATE UNIQUE INDEX lawyer_service_areas_unique ON lawyer_service_areas (lawyer_profile_id, state_id, coalesce(district_id, 0), coalesce(city_id, 0))');
        DB::statement('CREATE UNIQUE INDEX lawyer_service_areas_primary_unique ON lawyer_service_areas (lawyer_profile_id) WHERE is_primary = true');

        Schema::create('lawyer_verification_documents', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->string('document_type', 40);
            $table->foreignId('attachment_id')->constrained('attachments')->restrictOnDelete();
            $table->text('document_number_enc')->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('lawyer_verification_documents', 'lawyer_document_type_check', "document_type IN ('identity_proof','bar_certificate','education_certificate','address_proof','profile_photo','other')");
            db_check('lawyer_verification_documents', 'lawyer_document_status_check', "status IN ('pending','verified','rejected','expired')");
            $table->index(['lawyer_profile_id', 'document_type']);
            $table->index(['status', 'expires_on']);
        });

        Schema::create('verification_reviews', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('decision', 30);
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30)->nullable();
            $table->text('notes')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at')->useCurrent();
            db_index('verification_reviews', ['lawyer_profile_id', 'created_at DESC']);
        });
        apply_db_checks();
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_reviews');
        Schema::dropIfExists('lawyer_verification_documents');
        Schema::dropIfExists('lawyer_service_areas');
        Schema::dropIfExists('lawyer_languages');
        Schema::dropIfExists('lawyer_expertise');
        Schema::dropIfExists('lawyer_profiles');
    }
};
