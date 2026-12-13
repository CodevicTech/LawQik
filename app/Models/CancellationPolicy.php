<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CancellationPolicy extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'cancellation_policies';

    protected $fillable = [
        'scope_type',
        'scope_id',
        'hours_before',
        'refund_rate_bps',
        'fee_minor',
        'currency',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected $casts = [
        'scope_id' => 'integer',
        'hours_before' => 'integer',
        'refund_rate_bps' => 'integer',
        'fee_minor' => 'integer',
        'effective_from' => 'immutable_datetime',
        'effective_to' => 'immutable_datetime',
        'is_active' => 'boolean',
    ];
}
