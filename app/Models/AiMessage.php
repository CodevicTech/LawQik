<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMessage extends Model
{
    use HasFactory;
    use HasUlid;

    public const ROLE_USER = 'user';

    public const ROLE_ASSISTANT = 'assistant';

    public $timestamps = false;

    protected $table = 'ai_messages';

    protected $fillable = [
        'public_id',
        'conversation_id',
        'user_id',
        'role',
        'body',
        'sources',
        'metadata',
    ];

    protected $casts = [
        'sources' => 'array',
        'metadata' => 'array',
        'created_at' => 'immutable_datetime',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
