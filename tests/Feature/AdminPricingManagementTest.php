<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ConsultationType;
use App\Models\ExpertiseCategory;
use App\Models\PriceRule;

class AdminPricingManagementTest extends AdminTestCase
{
    public function test_admin_can_set_pricing_independently_for_each_mode(): void
    {
        $admin = $this->adminUser();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();
        $modes = ConsultationType::query()->whereIn('code', ['chat', 'voice', 'video'])->get()->keyBy('code');

        foreach (['chat' => [15, 100000], 'voice' => [30, 200000], 'video' => [45, 300000]] as $code => [$duration, $amount]) {
            $this->actingAs($admin)
                ->post(route('admin.pricing.store'), [
                    'scope_type' => 'category',
                    'scope_id' => $category->id,
                    'consultation_type_id' => $modes[$code]->id,
                    'duration_minutes' => $duration,
                    'amount_minor' => $amount,
                    'currency' => 'INR',
                    'effective_from' => now()->subDay()->toDateTimeString(),
                    'is_active' => 1,
                ])
                ->assertRedirect(route('admin.pricing.index'));
        }

        $this->assertSame(1, PriceRule::query()
            ->where('scope_type', 'category')
            ->where('scope_id', $category->id)
            ->where('consultation_type_id', $modes['chat']->id)
            ->where('duration_minutes', 15)
            ->where('is_active', true)
            ->count());
        $this->assertSame(1, PriceRule::query()
            ->where('scope_type', 'category')
            ->where('scope_id', $category->id)
            ->where('consultation_type_id', $modes['voice']->id)
            ->where('duration_minutes', 30)
            ->where('is_active', true)
            ->count());
        $this->assertSame(1, PriceRule::query()
            ->where('scope_type', 'category')
            ->where('scope_id', $category->id)
            ->where('consultation_type_id', $modes['video']->id)
            ->where('duration_minutes', 45)
            ->where('is_active', true)
            ->count());
    }

    public function test_admin_can_update_price_rule_amount_and_deactivate_it(): void
    {
        $admin = $this->adminUser();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();
        $type = ConsultationType::query()->where('code', 'video')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.pricing.store'), [
                'scope_type' => 'category',
                'scope_id' => $category->id,
                'consultation_type_id' => $type->id,
                'duration_minutes' => 45,
                'amount_minor' => 100000,
                'currency' => 'INR',
                'effective_from' => now()->subDay()->toDateTimeString(),
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.pricing.index'));

        $rule = PriceRule::query()
            ->where('scope_type', 'category')
            ->where('scope_id', $category->id)
            ->where('duration_minutes', 45)
            ->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.pricing.update', $rule), [
                'scope_type' => 'category',
                'scope_id' => $category->id,
                'consultation_type_id' => $type->id,
                'duration_minutes' => 45,
                'amount_minor' => 125000,
                'currency' => 'INR',
                'effective_from' => now()->subDay()->toDateTimeString(),
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.pricing.index'));

        $this->assertSame(125000, $rule->fresh()->amount_minor);

        $this->actingAs($admin)
            ->delete(route('admin.pricing.destroy', $rule))
            ->assertRedirect(route('admin.pricing.index'));

        $this->assertFalse($rule->fresh()->is_active);
    }

    public function test_admin_can_manage_commission_rules(): void
    {
        $admin = $this->adminUser();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.commission.store'), [
                'scope_type' => 'category',
                'scope_id' => $category->id,
                'rate_bps' => 1250,
                'fixed_minor' => 500,
                'cap_minor' => 100000,
                'currency' => 'INR',
                'effective_from' => now()->subDay()->toDateTimeString(),
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.commission.index'));

        $this->assertDatabaseHas('commission_rules', [
            'scope_type' => 'category',
            'scope_id' => $category->id,
            'rate_bps' => 1250,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.commission.index'))
            ->assertOk()
            ->assertSee('Platform commission')
            ->assertSee('12.50%');
    }

    public function test_pricing_forms_validate_modes_and_rates(): void
    {
        $admin = $this->adminUser();
        $type = ConsultationType::query()->where('code', 'chat')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.pricing.store'), [
                'scope_type' => 'category',
                'scope_id' => 1,
                'consultation_type_id' => $type->id,
                'duration_minutes' => 0,
                'amount_minor' => -1,
                'currency' => 'INR',
                'effective_from' => now()->toDateTimeString(),
            ])
            ->assertSessionHasErrors(['duration_minutes', 'amount_minor']);

        $this->actingAs($admin)
            ->post(route('admin.commission.store'), [
                'scope_type' => 'category',
                'scope_id' => 1,
                'rate_bps' => 12000,
                'currency' => 'INR',
                'effective_from' => now()->toDateTimeString(),
            ])
            ->assertSessionHasErrors('rate_bps');
    }
}
