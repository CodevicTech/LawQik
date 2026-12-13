<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'consultation_events';

    protected $fillable = [
        'consultation_id',
        'actor_type',
        'actor_id',
        'event_type',
        'from_status',
        'to_status',
        'payload',
    ];

    protected $casts = ['payload' => 'array'];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
