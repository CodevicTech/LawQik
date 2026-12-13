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
        'is_default',
    ];

    protected $hidden = ['account_number_enc', 'upi_id_enc'];

    protected $casts = [
        'is_verified' => 'boolean',
        'is_default' => 'boolean',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
