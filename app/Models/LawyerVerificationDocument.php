<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerVerificationDocument extends Model
{
    protected $table = 'lawyer_verification_documents';

    protected $fillable = [
        'lawyer_profile_id',
        'document_type',
        'attachment_id',
        'document_number_enc',
        'issued_on',
        'expires_on',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected $hidden = ['document_number_enc'];

    protected $casts = [
        'issued_on' => 'immutable_date',
        'expires_on' => 'immutable_date',
        'reviewed_at' => 'immutable_datetime',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
