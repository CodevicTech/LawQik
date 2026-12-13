<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerPriceChangeRequest extends Model
{
    use HasFactory;
    use HasUlid;

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'lawyer_price_change_requests';

    protected $fillable = [
        'lawyer_profile_id',
        'consultation_type_id',
        'duration_minutes',
        'current_amount_minor',
        'requested_amount_minor',
        'currency',
        'status',
        'lawyer_notes',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'current_amount_minor' => 'integer',
        'requested_amount_minor' => 'integer',
        'reviewed_at' => 'immutable_datetime',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function consultationType(): BelongsTo
    {
        return $this->belongsTo(ConsultationType::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
