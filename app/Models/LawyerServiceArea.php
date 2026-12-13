<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerServiceArea extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lawyer_service_areas';

    protected $fillable = [
        'lawyer_profile_id',
        'state_id',
        'district_id',
        'city_id',
        'is_primary',
    ];

    protected $casts = ['is_primary' => 'boolean'];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
