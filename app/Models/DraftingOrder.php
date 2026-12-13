<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DraftingOrder extends Model
{
    use HasFactory;
    use HasUlid;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_AI_DRAFTING = 'ai_drafting';

    public const STATUS_AWAITING_REVIEW = 'awaiting_review';

    public const STATUS_LAWYER_REVIEW = 'lawyer_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_FAILED = 'failed';

    protected $table = 'drafting_orders';

    protected $fillable = [
        'public_id',
        'user_id',
        'service_order_id',
        'assigned_lawyer_id',
        'draft_type',
        'language',
        'inputs',
        'status',
        'failure_reason',
        'approved_at',
        'delivered_at',
    ];

    protected $casts = [
        'inputs' => 'array',
        'approved_at' => 'immutable_datetime',
        'delivered_at' => 'immutable_datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function lawyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_lawyer_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DraftingVersion::class, 'order_id');
    }

    public function approvedVersion(): ?DraftingVersion
    {
        return $this->versions()->where('is_approved', true)->latest('version_number')->first();
    }
}
