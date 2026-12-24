<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Consultation extends Model
{
    use HasUlid;
    use SoftDeletes;

    protected $table = 'consultations';

    protected $fillable = [
        'public_id',
        'customer_id',
        'lawyer_profile_id',
        'consultation_type_id',
        'category_id',
        'subcategory_id',
        'mode',
        'status',
        'priority',
        'scheduled_at',
        'accepted_at',
        'started_at',
        'ended_at',
        'expires_at',
        'expected_duration_minutes',
        'billed_minutes',
        'actual_duration_minutes',
        'price_snapshot',
        'tax_snapshot',
        'commission_snapshot',
        'total_minor',
        'tax_minor',
        'platform_commission_minor',
        'lawyer_payout_minor',
        'currency',
        'assignment_attempts',
        'wait_requested_by',
        'cancellation_reason',
        'cancelled_by',
        'metadata',
    ];

    protected $casts = [
        'requested_at' => 'immutable_datetime',
        'scheduled_at' => 'immutable_datetime',
        'accepted_at' => 'immutable_datetime',
        'started_at' => 'immutable_datetime',
        'ended_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
        'priority' => 'integer',
        'expected_duration_minutes' => 'integer',
        'billed_minutes' => 'integer',
        'actual_duration_minutes' => 'integer',
        'price_snapshot' => 'array',
        'tax_snapshot' => 'array',
        'commission_snapshot' => 'array',
        'total_minor' => 'integer',
        'tax_minor' => 'integer',
        'platform_commission_minor' => 'integer',
        'lawyer_payout_minor' => 'integer',
        'assignment_attempts' => 'integer',
        'metadata' => 'array',
    ];

    public function requiresAdminAssignment(): bool
    {
        return data_get($this->price_snapshot, 'rules.document_review') !== null
            || data_get($this->price_snapshot, 'rules.custom_service.document_drafting') === true
            || data_get($this->price_snapshot, 'rules.custom_service.featured_business') === true
            || (bool) data_get($this->metadata,'manual_assignment');
    }

    public function scopeManualOrders($query)
    {
        return $query->where(fn ($q) => $q->whereNotNull('price_snapshot->rules->document_review')
            ->orWhereJsonContains('price_snapshot->rules->custom_service->document_drafting', true)
            ->orWhereJsonContains('price_snapshot->rules->custom_service->featured_business', true)
            ->orWhereJsonContains('metadata->manual_assignment', true));
    }

    public function clientCanUpload(): bool
    {
        return data_get($this->metadata, 'custom_service_id') === null
            || (bool) data_get($this->price_snapshot, 'rules.custom_service.allow_upload');
    }

    public function orderAnswers(): array
    {
        $stored = data_get($this->metadata, 'order_answers', []);
        if ($stored !== [] || ! data_get($this->metadata, 'custom_service_id')) {
            return $stored;
        }

        $fields = data_get($this->price_snapshot, 'rules.custom_service.fields', []);
        $labels = array_column($fields, 'label');
        if ($labels === []) {
            return [];
        }

        $pattern = implode('|', array_map(fn (string $label): string => preg_quote($label, '~'), $labels));
        preg_match_all('~\R{2,}('.$pattern.'):\R(.*?)(?=\R{2,}(?:'.$pattern.'):\R|\z)~s', (string) data_get($this->metadata, 'notes'), $matches, PREG_SET_ORDER);

        return array_map(fn (array $match): array => ['label' => $match[1], 'value' => trim($match[2])], $matches);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function consultationType(): BelongsTo
    {
        return $this->belongsTo(ConsultationType::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpertiseCategory::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ExpertiseSubcategory::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(ConsultationOffer::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ConsultationEvent::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConsultationMessage::class);
    }

    public function callSessions(): HasMany
    {
        return $this->hasMany(CallSession::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ConsultationNote::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(ConsultationReview::class);
    }

    public function cancellation(): HasOne
    {
        return $this->hasOne(ConsultationCancellation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function dispute(): HasOne
    {
        return $this->hasOne(Dispute::class);
    }
}
