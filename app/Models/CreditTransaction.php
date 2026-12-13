<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditTransaction extends Model
{
    use HasUlid;

    public const TYPE_PURCHASE = 'purchase';

    public const TYPE_GRANT = 'grant';

    public const TYPE_DEBIT = 'debit';

    public const TYPE_REFUND = 'refund';

    public const TYPE_EXPIRY = 'expiry';

    public $timestamps = false;

    protected $table = 'credit_transactions';

    protected $fillable = [
        'public_id',
        'account_id',
        'user_id',
        'type',
        'credits',
        'balance_after',
        'reason',
        'idempotency_key',
        'payment_id',
        'service_order_id',
        'metadata',
    ];

    protected $casts = [
        'credits' => 'integer',
        'balance_after' => 'integer',
        'metadata' => 'array',
        'created_at' => 'immutable_datetime',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerCreditAccount::class, 'account_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
