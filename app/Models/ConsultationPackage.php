<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationPackage extends Model
{
    use HasFactory;
    use HasUlid;

    public const ALLOWED_DURATIONS = [15, 30, 45];

    protected $table = 'consultation_packages';

    protected $fillable = [
        'public_id',
        'consultation_type_id',
        'duration_minutes',
        'price_minor',
        'currency',
        'followup_limit',
        'includes_written_summary',
        'cancellation_policy_id',
        'sort_order',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'consultation_type_id' => 'integer',
        'duration_minutes' => 'integer',
        'price_minor' => 'integer',
        'followup_limit' => 'integer',
        'includes_written_summary' => 'boolean',
        'cancellation_policy_id' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    public function consultationType(): BelongsTo
    {
        return $this->belongsTo(ConsultationType::class);
    }

    public function cancellationPolicy(): BelongsTo
    {
        return $this->belongsTo(CancellationPolicy::class);
    }

    /**
     * @param  Builder<ConsultationPackage>  $query
     * @return Builder<ConsultationPackage>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function isAllowedDuration(int $durationMinutes): bool
    {
        return in_array($durationMinutes, self::ALLOWED_DURATIONS, true);
    }
}
