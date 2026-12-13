<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExpertiseCategory;
use App\Models\ServiceFee;
use App\Models\WrittenAdviceOrder;

class AdminServiceFeeManagementTest extends AdminTestCase
{
    public function test_admin_can_create_and_update_a_written_advice_fee(): void
    {
        $admin = $this->adminUser();
        $category = ExpertiseCategory::query()->where('is_active', true)->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.service-fees.store'), [
                'service_type' => 'written_advice',
                'category_id' => $category->id,
                'title' => 'Category written advice',
                'description' => 'Written opinion for this category.',
                'amount_minor' => 150000,
                'tax_minor' => 27000,
                'platform_commission_minor' => 30000,
                'lawyer_payout_minor' => 120000,
                'currency' => 'INR',
                'followup_limit' => 3,
                'response_deadline_hours' => 12,
                'delivery_deadline_hours' => 48,
                'sort_order' => 5,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.service-fees.index'));

        $fee = ServiceFee::query()
            ->where('title', 'Category written advice')
            ->firstOrFail();

        $this->assertSame(177000, (int) $fee->total_minor);
        $this->assertSame(3, (int) $fee->followup_limit);

        $this->actingAs($admin)
            ->put(route('admin.service-fees.update', $fee), [
                'service_type' => 'written_advice',
                'category_id' => $category->id,
                'title' => 'Category written advice',
                'amount_minor' => 175000,
                'tax_minor' => 0,
                'platform_commission_minor' => 35000,
                'lawyer_payout_minor' => 140000,
                'currency' => 'INR',
                'followup_limit' => 2,
                'response_deadline_hours' => 24,
                'delivery_deadline_hours' => 72,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.service-fees.index'));

        $fee->refresh();

        $this->assertSame(175000, (int) $fee->total_minor);
        $this->assertSame(2, (int) $fee->followup_limit);
    }

    public function test_admin_service_fee_pages_render_and_validate_followup_limit(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('admin.service-fees.index'))
            ->assertOk()
            ->assertSee('Service fees');

        $this->actingAs($admin)
            ->get(route('admin.service-fees.create'))
            ->assertOk()
            ->assertSee('Add service fee');

        $this->actingAs($admin)
            ->post(route('admin.service-fees.store'), [
                'service_type' => 'written_advice',
                'title' => 'Invalid fee',
                'amount_minor' => 10000,
                'currency' => 'INR',
                'followup_limit' => 5,
                'response_deadline_hours' => 24,
                'delivery_deadline_hours' => 72,
            ])
            ->assertSessionHasErrors('followup_limit');
    }

    public function test_admin_can_deactivate_a_fee(): void
    {
        $admin = $this->adminUser();

        $fee = ServiceFee::query()->create([
            'service_type' => 'written_advice',
            'title' => 'Temporary fee',
            'amount_minor' => 50000,
            'tax_minor' => 0,
            'total_minor' => 50000,
            'platform_commission_minor' => 10000,
            'lawyer_payout_minor' => 40000,
            'currency' => 'INR',
            'followup_limit' => 2,
            'response_deadline_hours' => 24,
            'delivery_deadline_hours' => 72,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.service-fees.destroy', $fee))
            ->assertRedirect(route('admin.service-fees.index'));

        $this->assertFalse($fee->fresh()->is_active);
    }

    public function test_admin_can_review_written_advice_requests(): void
    {
        $admin = $this->adminUser();

        $order = WrittenAdviceOrder::factory()->create([
            'subject' => 'Consumer complaint against a builder',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.written-advice.index'))
            ->assertOk()
            ->assertSee('Written advice')
            ->assertSee('Consumer complaint against a builder');

        $this->actingAs($admin)
            ->get(route('admin.written-advice.show', $order))
            ->assertOk()
            ->assertSee($order->public_id)
            ->assertSee('Consumer complaint against a builder');
    }
}
