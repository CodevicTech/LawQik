<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LawyerServiceRequest extends Model
{
    protected $fillable = ['lawyer_profile_id', 'service_key', 'status', 'reason', 'reviewed_by'];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }
}
