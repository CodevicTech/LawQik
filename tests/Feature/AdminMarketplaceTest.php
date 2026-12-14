<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ConsultationType;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\PriceRule;
use App\Models\ServiceOrder;
use App\Models\WrittenAdviceOrder;
use App\Services\PricingService;
use Illuminate\Support\Facades\DB;

class AdminMarketplaceTest extends AdminTestCase
{
    public function test_admin_can_add_disable_and_remove_a_lawyer_and_seed_demo_profiles(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.lawyers.create'))->assertOk();
        $this->post(route('admin.lawyers.store'), [
            'display_name' => 'New Review Lawyer',
            'email' => 'new-lawyer@example.test',
            'password' => 'ExamplePassword42!',
            'password_confirmation' => 'ExamplePassword42!',
            'subcategory_id' => ExpertiseSubcategory::query()->where('is_active', true)->firstOrFail()->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $lawyer = LawyerProfile::query()->where('display_name', 'New Review Lawyer')->firstOrFail();
        $this->assertTrue($lawyer->user->hasRole('lawyer'));
        $this->assertFalse($lawyer->is_active);
        $this->get(route('admin.lawyers.show', $lawyer))->assertOk()->assertSee('Disable lawyer');
        $this->patch(route('admin.lawyers.account-status', $lawyer), ['active' => false])->assertRedirect();
        $this->assertSame('suspended', $lawyer->user->fresh()->status);
        $this->patch(route('admin.lawyers.account-status', $lawyer), ['active' => true])->assertRedirect();
        $this->assertSame('active', $lawyer->user->fresh()->status);
        $this->delete(route('admin.lawyers.destroy', $lawyer))->assertRedirect(route('admin.lawyers.index'));
        $this->assertSoftDeleted($lawyer);

        $this->post(route('admin.lawyers.demo'))->assertRedirect();
        $this->post(route('admin.lawyers.demo'))->assertRedirect();
        $this->assertSame(3, LawyerProfile::query()->where('display_name', 'like', 'Demo · %')
            ->where('is_active', false)->whereHas('user', fn ($query) => $query->where('status', 'suspended'))->count());
    }

    public function test_free_questions_show_the_full_question_and_all_answers(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']);
        $this->lawyerProfile($lawyer);
        $question = DB::table('community_posts')->insertGetId([
            'user_id' => $customer->id, 'section' => 'advice', 'title' => 'Question about a contract',
            'body' => 'Full contract question', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('community_responses')->insert([
            ['post_id' => $question, 'user_id' => $lawyer->id, 'body' => 'First answer', 'created_at' => now()],
            ['post_id' => $question, 'user_id' => $lawyer->id, 'body' => 'Second answer', 'created_at' => now()],
        ]);
        $this->actingAs($this->adminUser())->get(route('admin.free-questions.index'))
            ->assertOk()->assertSee('Question about a contract')->assertSee('2 answers');
        $this->get(route('admin.free-questions.show', $question))->assertOk()
            ->assertSee('Full contract question')->assertSee('First answer')->assertSee('Second answer');
    }

    public function test_base_prices_reach_quotes_and_preserve_a_lawyers_custom_price(): void
    {
        $admin = $this->adminUser();
        $customer = $this->userWithRoles(['customer']);
        $lawyer = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $subcategory = $this->expertiseFor($lawyer);
        $prices = [
            'chat' => [15 => 699, 30 => 1399, 45 => 2099],
            'voice' => [15 => 810, 30 => 1610, 45 => 2410],
            'video' => [15 => 1100, 30 => 2200, 45 => 3300],
        ];

        $this->actingAs($admin)->get(route('admin.pricing.base'))->assertOk()->assertSee('Audio call');
        $this->put(route('admin.pricing.base.update'), ['prices' => $prices])->assertRedirect()->assertSessionHasNoErrors();
        $pricing = app(PricingService::class);
        $this->assertSame(81000, $pricing->quote($customer, 'voice', $subcategory->id, 15, $lawyer->id)->base_minor);
        $this->assertSame(330000, $pricing->quote($customer, 'video', $subcategory->id, 45)->base_minor);

        PriceRule::query()->create([
            'scope_type' => 'lawyer', 'scope_id' => $lawyer->id,
            'consultation_type_id' => ConsultationType::query()->where('code', 'voice')->firstOrFail()->id,
            'duration_minutes' => 15, 'amount_minor' => 95000, 'currency' => 'INR',
            'effective_from' => now()->subMinute(), 'is_active' => true,
        ]);
        $this->assertSame(95000, $pricing->quote($customer, 'voice', $subcategory->id, 15, $lawyer->id)->base_minor);
    }

    public function test_admin_can_find_and_replace_the_lawyer_on_a_paid_written_order(): void
    {
        $customer = $this->userWithRoles(['customer']);
        $first = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $second = $this->lawyerProfile($this->userWithRoles(['lawyer'], ['account_type' => 'lawyer']));
        $subcategory = $this->expertiseFor($first);
        $this->expertiseFor($second);

        $order = ServiceOrder::factory()->create([
            'customer_id' => $customer->id, 'service_type' => 'written_advice', 'status' => ServiceOrder::STATUS_PAID,
        ]);
        $advice = WrittenAdviceOrder::factory()->create([
            'customer_id' => $customer->id, 'service_order_id' => $order->id,
            'category_id' => $subcategory->category_id, 'subcategory_id' => $subcategory->id,
            'lawyer_profile_id' => null, 'status' => WrittenAdviceOrder::STATUS_AWAITING_LAWYER,
        ]);
        $payment = Payment::query()->create([
            'customer_id' => $customer->id, 'service_order_id' => $order->id,
            'amount_minor' => 49900, 'total_minor' => 49900, 'currency' => 'INR',
            'provider' => 'manual', 'provider_payment_id' => 'paid-order-test', 'status' => 'captured', 'captured_at' => now(),
        ]);

        $this->actingAs($this->adminUser())->get(route('admin.paid-orders.index'))
            ->assertOk()->assertSee($order->public_id);
        $this->get(route('admin.paid-orders.show', $payment))->assertOk()->assertSee('Assign lawyer')->assertSee('Issue refund');
        $this->post(route('admin.paid-orders.assign', $payment), ['lawyer_profile_id' => $first->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($first->id, $advice->fresh()->lawyer_profile_id);
        $this->post(route('admin.paid-orders.assign', $payment), ['lawyer_profile_id' => $second->id])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($second->id, $advice->fresh()->lawyer_profile_id);

        $this->post(route('admin.paid-orders.close', $payment), ['reason' => 'Client requested closure.'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(WrittenAdviceOrder::STATUS_REFUNDED, $advice->fresh()->status);
        $this->assertSame('refunded', $payment->fresh()->status);
    }
}
