<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'invoices';

    protected $fillable = [
        'public_id',
        'invoice_type',
        'subject_user_id',
        'consultation_id',
        'service_order_id',
        'amount_minor',
        'tax_minor',
        'currency',
        'file_attachment_id',
        'issued_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'tax_minor' => 'integer',
        'issued_at' => 'immutable_datetime',
    ];

    public function subjectUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_user_id');
    }

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'file_attachment_id');
    }
}
