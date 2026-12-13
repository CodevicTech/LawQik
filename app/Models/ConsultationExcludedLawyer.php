<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationExcludedLawyer extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'consultation_excluded_lawyers';

    protected $fillable = [
        'consultation_id',
        'lawyer_profile_id',
        'reason',
        'excluded_until',
    ];

    protected $casts = ['excluded_until' => 'immutable_datetime'];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
