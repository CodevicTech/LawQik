<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationCancellation extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'consultation_cancellations';

    protected $fillable = [
        'consultation_id',
        'actor_type',
        'actor_id',
        'reason_code',
        'reason_text',
        'fee_minor',
        'refund_minor',
        'currency',
    ];

    protected $casts = [
        'fee_minor' => 'integer',
        'refund_minor' => 'integer',
    ];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }
}
