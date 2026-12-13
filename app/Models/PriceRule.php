<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PriceRule extends Model
{
    protected $table = 'price_rules';

    protected $fillable = [
        'scope_type',
        'scope_id',
        'consultation_type_id',
        'duration_minutes',
        'amount_minor',
        'currency',
        'effective_from',
        'effective_to',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'scope_id' => 'integer',
        'duration_minutes' => 'integer',
        'amount_minor' => 'integer',
        'effective_from' => 'immutable_datetime',
        'effective_to' => 'immutable_datetime',
        'is_active' => 'boolean',
    ];

    public function consultationType(): BelongsTo
    {
        return $this->belongsTo(ConsultationType::class);
    }
}
