<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificationReview extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'verification_reviews';

    protected $fillable = [
        'lawyer_profile_id',
        'reviewer_id',
        'decision',
        'previous_status',
        'new_status',
        'notes',
        'metadata',
    ];

    protected $casts = ['metadata' => 'array'];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
