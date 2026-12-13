<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasUlid;

    protected $table = 'payments';

    protected $fillable = [
        'public_id',
        'consultation_id',
        'service_order_id',
        'customer_id',
        'amount_minor',
        'tax_minor',
        'total_minor',
        'discount_minor',
        'coupon_id',
        'currency',
        'provider',
        'provider_order_id',
        'provider_payment_id',
        'method',
        'status',
        'authorized_at',
        'captured_at',
        'failed_at',
        'metadata',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'tax_minor' => 'integer',
        'total_minor' => 'integer',
        'discount_minor' => 'integer',
        'coupon_id' => 'integer',
        'authorized_at' => 'immutable_datetime',
        'captured_at' => 'immutable_datetime',
        'failed_at' => 'immutable_datetime',
        'metadata' => 'array',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
