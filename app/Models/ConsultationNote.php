<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConsultationNote extends Model
{
    use SoftDeletes;

    protected $table = 'consultation_notes';

    protected $fillable = [
        'consultation_id',
        'author_id',
        'note',
        'is_private',
    ];

    protected $casts = ['is_private' => 'boolean'];

    public function consultation(): BelongsTo
    {
        return $this->belongsTo(Consultation::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
