<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    use HasUlid;

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REFUSED = 'refused';

    public $timestamps = false;

    protected $table = 'ai_usage_logs';

    protected $fillable = [
        'public_id',
        'user_id',
        'request_id',
        'provider',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'cost_minor',
        'status',
        'latency_ms',
        'error',
        'metadata',
    ];

    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'cost_minor' => 'integer',
        'latency_ms' => 'integer',
        'metadata' => 'array',
        'created_at' => 'immutable_datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
