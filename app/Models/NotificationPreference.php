<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    public const CREATED_AT = null;

    protected $table = 'notification_preferences';

    protected $fillable = [
        'user_id',
        'event_type',
        'channel',
        'is_enabled',
    ];

    protected $casts = ['is_enabled' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
