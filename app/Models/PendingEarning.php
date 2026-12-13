<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PendingEarning extends Model
{
    protected $table = 'pending_earnings';

    protected $fillable = [
        'lawyer_profile_id',
        'consultation_id',
        'service_order_id',
        'currency',
        'gross_minor',
        'commission_minor',
        'gateway_fee_minor',
        'tax_minor',
        'net_minor',
        'status',
        'available_at',
    ];

    protected $casts = [
        'gross_minor' => 'integer',
        'commission_minor' => 'integer',
        'gateway_fee_minor' => 'integer',
        'tax_minor' => 'integer',
        'net_minor' => 'integer',
        'available_at' => 'immutable_datetime',
    ];

    public function lawyerProfile(): BelongsTo
    {
        return $this->belongsTo(LawyerProfile::class);
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }
}
