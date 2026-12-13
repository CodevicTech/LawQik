<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxRule extends Model
{
    protected $table = 'tax_rules';

    protected $fillable = [
        'scope_type',
        'scope_id',
        'tax_code',
        'rate_bps',
        'effective_from',
        'effective_to',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'scope_id' => 'integer',
        'rate_bps' => 'integer',
        'effective_from' => 'immutable_datetime',
        'effective_to' => 'immutable_datetime',
        'is_active' => 'boolean',
    ];
}
