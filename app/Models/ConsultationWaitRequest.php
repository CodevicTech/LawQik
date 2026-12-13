<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationWaitRequest extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'consultation_wait_requests';

    protected $fillable = [
        'consultation_id',
        'offer_id',
        'lawyer_profile_id',
        'requested_at',
        'decision_deadline_at',
        'customer_decision',
        'decided_at',
        'notes',
    ];

    protected $casts = [
        'requested_at' => 'immutable_datetime',
        'decision_deadline_at' => 'immutable_datetime',
        'decided_at' => 'immutable_datetime',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(ConsultationOffer::class, 'offer_id');
    }

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
