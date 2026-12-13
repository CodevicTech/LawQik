<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WrittenAdviceOrder extends Model
{
    use HasFactory;
    use HasUlid;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_AWAITING_LAWYER = 'awaiting_lawyer';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DISPUTED = 'disputed';

    protected $table = 'written_advice_orders';

    protected $fillable = [
        'public_id',
        'service_order_id',
        'customer_id',
        'lawyer_profile_id',
        'service_fee_id',
        'category_id',
        'subcategory_id',
        'status',
        'language',
        'subject',
        'question',
        'followup_limit',
        'followups_used',
        'deliverable_attachment_id',
        'price_snapshot',
        'metadata',
        'assigned_at',
        'response_deadline_at',
        'delivery_deadline_at',
        'delivered_at',
        'completed_at',
        'cancelled_at',
        'refunded_at',
        'cancellation_reason',
    ];

    protected $casts = [
        'service_order_id' => 'integer',
        'customer_id' => 'integer',
        'lawyer_profile_id' => 'integer',
        'service_fee_id' => 'integer',
        'category_id' => 'integer',
        'subcategory_id' => 'integer',
        'followup_limit' => 'integer',
        'followups_used' => 'integer',
        'deliverable_attachment_id' => 'integer',
        'price_snapshot' => 'array',
        'metadata' => 'array',
        'assigned_at' => 'immutable_datetime',
        'response_deadline_at' => 'immutable_datetime',
        'delivery_deadline_at' => 'immutable_datetime',
        'delivered_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
        'refunded_at' => 'immutable_datetime',
    ];

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function serviceFee(): BelongsTo
    {
        return $this->belongsTo(ServiceFee::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpertiseCategory::class, 'category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ExpertiseSubcategory::class, 'subcategory_id');
    }

    public function deliverable(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'deliverable_attachment_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WrittenAdviceMessage::class)->orderBy('created_at');
    }

    public function isPendingPayment(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT;
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_CANCELLED,
            self::STATUS_REFUNDED,
            self::STATUS_REJECTED,
            self::STATUS_EXPIRED,
        ], true);
    }
}
