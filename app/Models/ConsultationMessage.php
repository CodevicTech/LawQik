<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationMessage extends Model
{
    use SoftDeletes;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $table = 'consultation_messages';

    protected $fillable = [
        'consultation_id',
        'sender_type',
        'sender_user_id',
        'body',
        'attachment_id',
        'is_read',
        'sent_at',
        'edited_at',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'sent_at' => 'immutable_datetime',
        'edited_at' => 'immutable_datetime',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }
}
