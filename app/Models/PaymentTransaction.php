<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'payment_transactions';

    protected $fillable = [
        'payment_id',
        'type',
        'amount_minor',
        'currency',
        'provider_transaction_id',
        'status',
        'payload',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'payload' => 'array',
    ];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
