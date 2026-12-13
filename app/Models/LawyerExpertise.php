<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerExpertise extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lawyer_expertise';

    protected $fillable = [
        'lawyer_profile_id',
        'subcategory_id',
        'proficiency_level',
        'experience_years',
        'is_primary',
        'is_active',
    ];

    protected $casts = [
        'experience_years' => 'integer',
        'is_primary' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ExpertiseSubcategory::class);
    }
}
