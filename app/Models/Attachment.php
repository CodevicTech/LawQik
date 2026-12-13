<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attachment extends Model
{
    use HasUlid;
    use SoftDeletes;

    public $timestamps = false;

    protected $table = 'attachments';

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    protected $fillable = [
        'attachable_type',
        'attachable_id',
        'purpose',
        'disk_path',
        'original_file_name',
        'mime_type',
        'size_bytes',
        'checksum_sha256',
        'scan_status',
        'scanned_at',
        'uploaded_by',
        'is_private',
    ];

    protected $casts = [
        'size_bytes' => 'integer',
        'scanned_at' => 'immutable_datetime',
        'is_private' => 'boolean',
    ];

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
