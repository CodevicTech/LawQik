<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DocumentAnalysisOrder extends Model
{
    use HasFactory;
    use HasUlid;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_EXTRACTION_FAILED = 'extraction_failed';

    public const STATUS_ANALYSIS_FAILED = 'analysis_failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    protected $table = 'document_analysis_orders';

    protected $fillable = [
        'public_id',
        'user_id',
        'attachment_id',
        'service_order_id',
        'assigned_lawyer_id',
        'language',
        'lawyer_review_requested',
        'status',
        'failure_reason',
        'retention_until',
        'completed_at',
    ];

    protected $casts = [
        'lawyer_review_requested' => 'boolean',
        'retention_until' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function lawyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_lawyer_id');
    }

    public function result(): HasOne
    {
        return $this->hasOne(DocumentAnalysisResult::class, 'order_id');
    }
}
