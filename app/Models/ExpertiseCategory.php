<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ExpertiseCategory extends Model
{
    use SoftDeletes;

    protected $table = 'expertise_categories';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'icon_path',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function subcategories(): HasMany
    {
        return $this->hasMany(ExpertiseSubcategory::class, 'category_id');
    }
}
