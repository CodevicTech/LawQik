<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WrittenAdviceMessage extends Model
{
    use HasFactory;
    use HasUlid;

    public const UPDATED_AT = null;

    protected $table = 'written_advice_messages';

    protected $fillable = [
        'public_id',
        'written_advice_order_id',
        'sender_id',
        'sender_role',
        'kind',
        'body',
        'attachment_id',
        'is_read',
    ];

    protected $casts = [
        'written_advice_order_id' => 'integer',
        'sender_id' => 'integer',
        'attachment_id' => 'integer',
        'is_read' => 'boolean',
    ];

    public function writtenAdviceOrder(): BelongsTo
    {
        return $this->belongsTo(WrittenAdviceOrder::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Attachment::class);
    }
}
