<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerBusySlot extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lawyer_busy_slots';

    protected $fillable = [
        'lawyer_profile_id',
        'consultation_id',
        'reason',
        'during',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
