<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerWallet extends Model
{
    public const CREATED_AT = null;

    protected $table = 'lawyer_wallets';

    protected $primaryKey = 'lawyer_profile_id';

    public $incrementing = false;

    protected $fillable = [
        'lawyer_profile_id',
        'currency',
        'available_minor',
        'pending_minor',
        'lifetime_earned_minor',
        'version',
    ];

    protected $casts = [
        'available_minor' => 'integer',
        'pending_minor' => 'integer',
        'lifetime_earned_minor' => 'integer',
        'version' => 'integer',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
