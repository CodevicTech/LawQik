<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceFee extends Model
{
    public const CUSTOM = 'custom_service';

    public function scopeCustomCatalogue(Builder $query): Builder
    {
        return $query->where('service_type', self::CUSTOM)->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()))
            ->whereHas('subcategory', fn (Builder $q) => $q->where('is_active', true)
                ->whereHas('category', fn (Builder $category) => $category->where('is_active', true)));
    }

    public function catalogueEntry(): array
    {
        $fields = data_get($this->metadata, 'fields', []);

        return [
            ...$this->only(['public_id', 'title', 'description', 'subcategory_id', 'total_minor']),
            'expertise' => $this->subcategory?->name,
            'allow_upload' => (bool) data_get($this->metadata, 'allow_upload', false),
            'featured_business' => (bool) data_get($this->metadata, 'featured_business', false),
            'fields' => $fields,
            'form_revision' => hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)),
        ];
    }

    use HasFactory;
    use HasUlid;

    protected $table = 'service_fees';

    protected $fillable = [
        'public_id',
        'service_type',
        'category_id',
        'subcategory_id',
        'title',
        'description',
        'amount_minor',
        'tax_minor',
        'total_minor',
        'platform_commission_minor',
        'lawyer_payout_minor',
        'currency',
        'followup_limit',
        'response_deadline_hours',
        'delivery_deadline_hours',
        'sort_order',
        'is_active',
        'effective_from',
        'effective_to',
        'metadata',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'subcategory_id' => 'integer',
        'amount_minor' => 'integer',
        'tax_minor' => 'integer',
        'total_minor' => 'integer',
        'platform_commission_minor' => 'integer',
        'lawyer_payout_minor' => 'integer',
        'followup_limit' => 'integer',
        'response_deadline_hours' => 'integer',
        'delivery_deadline_hours' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'effective_from' => 'immutable_datetime',
        'effective_to' => 'immutable_datetime',
        'metadata' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpertiseCategory::class, 'category_id');
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ExpertiseSubcategory::class, 'subcategory_id');
    }

    public function writtenAdviceOrders(): HasMany
    {
        return $this->hasMany(WrittenAdviceOrder::class);
    }

    public function isCurrentlyActive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = now();

        if ($this->effective_from !== null && $this->effective_from->isAfter($now)) {
            return false;
        }

        return ! ($this->effective_to !== null && $this->effective_to->isBefore($now));
    }
}
