<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\HasUlid;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AiCreditPackage extends Model
{
    use HasFactory;
    use HasUlid;

    protected $table = 'ai_credit_packages';

    protected $fillable = [
        'public_id',
        'code',
        'name',
        'description',
        'credits',
        'price_minor',
        'currency',
        'validity_days',
        'sort_order',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'credits' => 'integer',
        'price_minor' => 'integer',
        'validity_days' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    /**
     * @param  Builder<AiCreditPackage>  $query
     * @return Builder<AiCreditPackage>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
