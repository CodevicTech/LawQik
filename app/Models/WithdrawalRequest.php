<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WithdrawalRequest extends Model
{
    use HasUlid;

    protected $table = 'withdrawal_requests';

    protected $fillable = [
        'public_id',
        'lawyer_profile_id',
        'payout_account_id',
        'amount_minor',
        'fee_minor',
        'net_minor',
        'currency',
        'status',
        'requested_at',
        'reviewed_by',
        'reviewed_at',
        'paid_at',
        'provider_reference',
        'failure_reason',
        'metadata',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'fee_minor' => 'integer',
        'net_minor' => 'integer',
        'requested_at' => 'immutable_datetime',
        'reviewed_at' => 'immutable_datetime',
        'paid_at' => 'immutable_datetime',
        'metadata' => 'array',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(PayoutAccount::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
