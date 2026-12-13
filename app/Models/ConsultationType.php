<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultationType extends Model
{
    public $timestamps = false;

    protected $table = 'consultation_types';

    protected $fillable = [
        'code',
        'name',
        'description',
        'default_duration_minutes',
        'billing_mode',
        'initial_minutes',
        'increment_minutes',
        'grace_minutes',
        'sort_order',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'default_duration_minutes' => 'integer',
        'initial_minutes' => 'integer',
        'increment_minutes' => 'integer',
        'grace_minutes' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];
}
