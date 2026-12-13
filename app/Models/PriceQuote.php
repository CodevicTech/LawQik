<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceQuote extends Model
{
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'price_quotes';

    protected $fillable = [
        'customer_id',
        'consultation_type_id',
        'subcategory_id',
        'duration_minutes',
        'base_minor',
        'tax_minor',
        'total_minor',
        'currency',
        'price_snapshot',
        'expires_at',
    ];

    protected $casts = [
        'duration_minutes' => 'integer',
        'base_minor' => 'integer',
        'tax_minor' => 'integer',
        'total_minor' => 'integer',
        'price_snapshot' => 'array',
        'expires_at' => 'immutable_datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function consultationType(): BelongsTo
    {
        return $this->belongsTo(ConsultationType::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ExpertiseSubcategory::class);
    }
}
