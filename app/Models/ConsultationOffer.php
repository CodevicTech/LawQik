<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationOffer extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'consultation_offers';

    protected $fillable = [
        'consultation_id',
        'lawyer_profile_id',
        'attempt_no',
        'status',
        'score',
        'offered_at',
        'expires_at',
        'responded_at',
        'response_note',
    ];

    protected $casts = [
        'attempt_no' => 'integer',
        'score' => 'decimal:2',
        'offered_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
        'responded_at' => 'immutable_datetime',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
