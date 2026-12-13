<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CallSession extends Model
{
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'call_sessions';

    protected $fillable = [
        'public_id',
        'consultation_id',
        'attempt_no',
        'provider',
        'room_name',
        'status',
        'recording_enabled',
        'recording_attachment_id',
        'ice_servers_snapshot',
        'started_at',
        'connected_at',
        'ended_at',
        'duration_seconds',
        'metadata',
    ];

    protected $casts = [
        'attempt_no' => 'integer',
        'recording_enabled' => 'boolean',
        'ice_servers_snapshot' => 'array',
        'started_at' => 'immutable_datetime',
        'connected_at' => 'immutable_datetime',
        'ended_at' => 'immutable_datetime',
        'duration_seconds' => 'integer',
        'metadata' => 'array',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(CallParticipant::class);
    }

    public function recording(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'recording_attachment_id');
    }
}
