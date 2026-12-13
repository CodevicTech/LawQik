<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReconciliationRecord extends Model
{
    protected $table = 'reconciliation_records';

    protected $fillable = [
        'period',
        'provider',
        'expected_count',
        'actual_count',
        'expected_amount_minor',
        'actual_amount_minor',
        'discrepancies',
        'has_discrepancy',
        'checked_at',
    ];

    protected $casts = [
        'expected_count' => 'integer',
        'actual_count' => 'integer',
        'expected_amount_minor' => 'integer',
        'actual_amount_minor' => 'integer',
        'discrepancies' => 'array',
        'has_discrepancy' => 'boolean',
        'checked_at' => 'immutable_datetime',
    ];
}
