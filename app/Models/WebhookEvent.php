<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'webhook_events';

    protected $fillable = [
        'provider',
        'event_id',
        'event_type',
        'payload',
        'signature_valid',
        'status',
        'attempts',
        'error',
        'received_at',
        'processed_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'signature_valid' => 'boolean',
        'received_at' => 'immutable_datetime',
        'processed_at' => 'immutable_datetime',
    ];
}
