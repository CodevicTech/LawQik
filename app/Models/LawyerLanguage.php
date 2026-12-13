<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerLanguage extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'lawyer_languages';

    protected $primaryKey = null;

    protected $fillable = ['lawyer_profile_id', 'language_code', 'proficiency'];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class, 'language_code', 'code');
    }
}
