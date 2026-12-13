<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ApiServiceSetting extends Model
{
    use HasFactory;

    public const CREATED_AT = null;

    protected $table = 'api_service_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'group',
        'label',
        'value',
        'secret_enc',
        'is_secret',
        'is_public',
        'description',
        'updated_by',
    ];

    protected $hidden = ['secret_enc'];

    protected $casts = [
        'value' => 'array',
        'is_secret' => 'boolean',
        'is_public' => 'boolean',
    ];
}
