<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CouponRedemption extends Model
{
    use HasUlid;

    public const STATUS_APPLIED = 'applied';

    public const STATUS_RELEASED = 'released';

    public const STATUS_REFUNDED = 'refunded';

    protected $table = 'coupon_redemptions';

    public $timestamps = false;

    protected $fillable = [
        'public_id',
        'coupon_id',
        'user_id',
        'payment_id',
        'service_order_id',
        'service_type',
        'original_amount_minor',
        'discount_minor',
        'final_amount_minor',
        'commission_minor',
        'currency',
        'status',
        'metadata',
    ];

    protected $casts = [
        'original_amount_minor' => 'integer',
        'discount_minor' => 'integer',
        'final_amount_minor' => 'integer',
        'commission_minor' => 'integer',
        'metadata' => 'array',
        'created_at' => 'immutable_datetime',
    ];

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(PromotionalOffer::class, 'coupon_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
