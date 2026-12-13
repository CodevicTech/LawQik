<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallParticipant extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'call_participants';

    protected $fillable = [
        'call_session_id',
        'user_id',
        'role',
        'joined_at',
        'left_at',
        'connection_quality',
        'recording_consented_at',
    ];

    protected $casts = [
        'joined_at' => 'immutable_datetime',
        'left_at' => 'immutable_datetime',
        'recording_consented_at' => 'immutable_datetime',
    ];

    public function callSession(): BelongsTo
    {
        return $this->belongsTo(CallSession::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
