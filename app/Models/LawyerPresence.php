<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerPresence extends Model
{
    public $timestamps = false;

    protected $table = 'lawyer_presence';

    protected $primaryKey = 'lawyer_profile_id';

    public $incrementing = false;

    protected $fillable = [
        'lawyer_profile_id',
        'status',
        'current_load',
        'max_concurrent',
        'socket_id',
        'auto_assign_enabled',
        'last_seen_at',
        'version',
    ];

    protected $casts = [
        'current_load' => 'integer',
        'max_concurrent' => 'integer',
        'auto_assign_enabled' => 'boolean',
        'last_seen_at' => 'immutable_datetime',
        'version' => 'integer',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
