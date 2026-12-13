<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerAvailabilityOverride extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lawyer_availability_overrides';

    protected $fillable = [
        'lawyer_profile_id',
        'date',
        'start_time',
        'end_time',
        'is_blocked',
        'reason',
    ];

    protected $casts = [
        'date' => 'immutable_date',
        'is_blocked' => 'boolean',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
