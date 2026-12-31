<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class LawyerProfile extends Model
{
    public function offers(string $service): bool
    {
        return ! in_array('disabled:'.$service, $this->offered_service_ids ?? [], true);
    }

    use SoftDeletes;

    protected $table = 'lawyer_profiles';

    protected $fillable = [
        'user_id',
        'display_name',
        'slug',
        'bar_registration_number',
        'bar_council',
        'enrollment_year',
        'practice_state_id',
        'practice_city_id',
        'experience_years',
        'bio',
        'verification_status',
        'is_active',
        'accepts_instant',
        'consultation_modes',
        'instant_modes',
        'public_phone',
        'practice_courts',
        'high_court',
        'court_district_id',
        'offered_service_ids',
        'approved_at',
    ];

    public function courtDistrict(): BelongsTo
    {
        return $this->belongsTo(District::class, 'court_district_id');
    }

    protected $casts = [
        'enrollment_year' => 'integer',
        'consultation_modes' => 'array',
        'instant_modes' => 'array',
        'practice_courts' => 'array',
        'offered_service_ids' => 'array',
        'blocked_services' => 'array',
        'experience_years' => 'integer',
        'average_rating' => 'decimal:2',
        'acceptance_rate' => 'decimal:2',
        'is_active' => 'boolean',
        'accepts_instant' => 'boolean',
        'approved_at' => 'immutable_datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function practiceState(): BelongsTo
    {
        return $this->belongsTo(State::class, 'practice_state_id');
    }

    public function practiceCity(): BelongsTo
    {
        return $this->belongsTo(City::class, 'practice_city_id');
    }

    public function expertise(): HasMany
    {
        return $this->hasMany(LawyerExpertise::class);
    }

    public function languages(): HasMany
    {
        return $this->hasMany(LawyerLanguage::class);
    }

    public function serviceAreas(): HasMany
    {
        return $this->hasMany(LawyerServiceArea::class);
    }

    public function verificationDocuments(): HasMany
    {
        return $this->hasMany(LawyerVerificationDocument::class);
    }

    public function availability(): HasMany
    {
        return $this->hasMany(LawyerAvailability::class);
    }

    public function presence(): HasOne
    {
        return $this->hasOne(LawyerPresence::class);
    }

    public function instantModes(): array
    {
        $enabled = $this->consultation_modes ?? ['chat', 'voice', 'video'];
        return array_values(array_intersect($enabled, $this->instant_modes ?? $enabled));
    }

    public function isOnline(): bool
    {
        $presence = $this->relationLoaded('presence') ? $this->presence : null;

        return $presence?->status === 'online'
            && $presence->last_seen_at?->gte(now()->subSeconds((int) config('consultation.presence_ttl_seconds', 90)));
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(LawyerWallet::class);
    }

    public function consultations(): HasMany
    {
        return $this->hasMany(Consultation::class);
    }

    public function publishedReviews(): HasMany
    {
        return $this->hasMany(ConsultationReview::class)->where('status', 'published');
    }
}
