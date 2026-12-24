<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PayoutAccount extends Model
{
    use SoftDeletes;

    protected $table = 'payout_accounts';

    protected $fillable = [
        'lawyer_profile_id',
        'type',
        'holder_name',
        'bank_name',
        'account_number_enc',
        'ifsc',
        'upi_id_enc',
        'is_verified',
        'is_default', 'replaces_id', 'requested_default', 'review_status', 'review_reason', 'reviewed_at', 'reviewed_by',
    ];

    protected $hidden = ['account_number_enc', 'upi_id_enc'];

    protected $casts = [
        'reviewed_at' => 'datetime', 'requested_default' => 'boolean', 'is_verified' => 'boolean',
        'is_default' => 'boolean',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
