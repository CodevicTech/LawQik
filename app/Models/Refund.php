<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'refunds';

    protected $fillable = [
        'public_id',
        'payment_id',
        'consultation_id',
        'service_order_id',
        'amount_minor',
        'currency',
        'reason',
        'status',
        'requested_by',
        'approved_by',
        'provider_refund_id',
        'processed_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'processed_at' => 'immutable_datetime',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
