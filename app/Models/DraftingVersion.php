<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DraftingVersion extends Model
{
    use HasFactory;
    use HasUlid;

    public const AUTHOR_AI = 'ai';

    public const AUTHOR_LAWYER = 'lawyer';

    protected $table = 'drafting_versions';

    protected $fillable = [
        'public_id',
        'order_id',
        'version_number',
        'author_role',
        'author_id',
        'content_path',
        'is_approved',
        'approved_by',
        'approved_at',
        'metadata',
    ];

    protected $casts = [
        'is_approved' => 'boolean',
        'approved_at' => 'immutable_datetime',
        'metadata' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(DraftingOrder::class, 'order_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
