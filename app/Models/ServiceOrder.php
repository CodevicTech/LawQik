<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ServiceOrder extends Model
{
    use HasFactory;
    use HasUlid;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_PAYMENT_FAILED = 'payment_failed';

    public const STATUS_CHARGEBACK = 'chargeback';

    protected $table = 'service_orders';

    protected $fillable = [
        'public_id',
        'customer_id',
        'service_type',
        'service_id',
        'status',
        'amount_minor',
        'tax_minor',
        'discount_minor',
        'total_minor',
        'platform_commission_minor',
        'lawyer_payout_minor',
        'currency',
        'price_snapshot',
        'metadata',
        'paid_at',
        'completed_at',
        'cancelled_at',
        'expires_at',
    ];

    protected $casts = [
        'service_id' => 'integer',
        'amount_minor' => 'integer',
        'tax_minor' => 'integer',
        'discount_minor' => 'integer',
        'total_minor' => 'integer',
        'platform_commission_minor' => 'integer',
        'lawyer_payout_minor' => 'integer',
        'price_snapshot' => 'array',
        'metadata' => 'array',
        'paid_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
        'cancelled_at' => 'immutable_datetime',
        'expires_at' => 'immutable_datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ServiceOrderEvent::class);
    }

    public function writtenAdviceOrder(): HasOne
    {
        return $this->hasOne(WrittenAdviceOrder::class);
    }

    public function draftingOrder(): HasOne
    {
        return $this->hasOne(DraftingOrder::class);
    }

    public function documentAnalysisOrder(): HasOne
    {
        return $this->hasOne(DocumentAnalysisOrder::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function isPendingPayment(): bool
    {
        return $this->status === self::STATUS_PENDING_PAYMENT;
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null
            && ! in_array($this->status, [self::STATUS_PENDING_PAYMENT, self::STATUS_PAYMENT_FAILED], true);
    }

    public function scopeNeedsLawyer($query)
    {
        return $query->whereIn('status',[self::STATUS_PAID,self::STATUS_IN_PROGRESS])
            ->whereHas('payments',fn ($q)=>$q->whereIn('status',['captured','partially_refunded']))
            ->where(fn ($q)=>$q->whereHas('draftingOrder',fn ($d)=>$d->whereNull('assigned_lawyer_id')
                ->whereIn('status',[DraftingOrder::STATUS_AWAITING_REVIEW,DraftingOrder::STATUS_LAWYER_REVIEW]))
                ->orWhereHas('documentAnalysisOrder',fn ($d)=>$d->whereNull('assigned_lawyer_id')->where('lawyer_review_requested',true)
                    ->whereIn('status',[DocumentAnalysisOrder::STATUS_PROCESSING,DocumentAnalysisOrder::STATUS_COMPLETED])
                    ->whereDoesntHave('result',fn ($r)=>$r->where('advocate_reviewed',true))));
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_COMPLETED,
            self::STATUS_CANCELLED,
            self::STATUS_REFUNDED,
            self::STATUS_PAYMENT_FAILED,
        ], true);
    }
}
