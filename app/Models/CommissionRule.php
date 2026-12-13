<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommissionRule extends Model
{
    protected $table = 'commission_rules';

    protected $fillable = [
        'scope_type',
        'scope_id',
        'rate_bps',
        'fixed_minor',
        'cap_minor',
        'currency',
        'effective_from',
        'effective_to',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'scope_id' => 'integer',
        'rate_bps' => 'integer',
        'fixed_minor' => 'integer',
        'cap_minor' => 'integer',
        'effective_from' => 'immutable_datetime',
        'effective_to' => 'immutable_datetime',
        'is_active' => 'boolean',
    ];
}
