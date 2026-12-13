<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LegalSource extends Model
{
    use HasFactory;
    use HasUlid;

    protected $table = 'legal_sources';

    protected $fillable = [
        'public_id',
        'title',
        'url',
        'description',
        'language',
        'citation',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * @param  Builder<LegalSource>  $query
     * @return Builder<LegalSource>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
