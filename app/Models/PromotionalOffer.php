<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PromotionalOffer extends Model
{
    use HasFactory;

    protected $table = 'promotional_offers';

    protected $fillable = [
        'code',
        'title',
        'description',
        'discount_type',
        'discount_value',
        'max_discount_minor',
        'min_order_minor',
        'usage_limit',
        'per_user_limit',
        'used_count',
        'starts_at',
        'ends_at',
        'is_active',
        'applies_to_service',
        'category_id',
        'first_purchase_only',
        'minimum_quantity',
        'combinable',
        'campaign_budget_minor',
        'customer_group',
        'metadata',
    ];

    protected $casts = [
        'discount_value' => 'integer',
        'max_discount_minor' => 'integer',
        'min_order_minor' => 'integer',
        'usage_limit' => 'integer',
        'per_user_limit' => 'integer',
        'used_count' => 'integer',
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
        'is_active' => 'boolean',
        'category_id' => 'integer',
        'first_purchase_only' => 'boolean',
        'minimum_quantity' => 'integer',
        'combinable' => 'boolean',
        'campaign_budget_minor' => 'integer',
        'metadata' => 'array',
    ];

    protected $attributes = [
        'applies_to_service' => 'all',
        'customer_group' => 'all',
        'minimum_quantity' => 1,
        'combinable' => false,
        'first_purchase_only' => false,
    ];

    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class, 'coupon_id');
    }
}
