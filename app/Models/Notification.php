<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notifications';

    protected $fillable = [
        'user_id',
        'channel',
        'event_type',
        'title',
        'body',
        'data',
        'status',
        'read_at',
        'sent_at',
        'failure_reason',
    ];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'immutable_datetime',
        'sent_at' => 'immutable_datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
