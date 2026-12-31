<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\HomepageBanner;
use App\Models\PromotionalOffer;
use App\Models\StaticPage;

class AdminContentManagementTest extends AdminTestCase
{
    public function test_app_policies_only_show_published_policy_pages(): void
    {
        $page = StaticPage::query()->create([
            'slug' => 'terms-and-conditions',
            'title' => 'Terms and conditions',
            'body' => 'Published policy text.',
            'is_published' => false,
        ]);
        $url = '/api/v1/policies/terms-and-conditions';

        $this->getJson($url)->assertNotFound();
        $page->update(['is_published' => true]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.body', 'Published policy text.');
        $this->getJson('/api/v1/policies/about')->assertNotFound();
    }

    public function test_admin_can_manage_promotional_offers(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->get(route('admin.offers.index'))
            ->assertOk()
            ->assertSee('Offers & coupons');

        $this->actingAs($admin)
            ->post(route('admin.offers.store'), [
                'code' => 'WELCOME10',
                'title' => 'Welcome discount',
                'description' => 'First consultation offer.',
                'discount_type' => 'percent',
                'discount_value' => 1000,
                'max_discount_minor' => 50000,
                'min_order_minor' => 100000,
                'usage_limit' => 100,
                'per_user_limit' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.offers.index'));

        $offer = PromotionalOffer::query()->where('code', 'WELCOME10')->firstOrFail();
        $this->assertTrue($offer->is_active);

        $this->actingAs($admin)
            ->get(route('admin.offers.index'))
            ->assertOk()
            ->assertSee('WELCOME10')
            ->assertSee('10.00%');

        $this->actingAs($admin)
            ->put(route('admin.offers.update', $offer), [
                'code' => 'WELCOME10',
                'title' => 'Welcome discount updated',
                'discount_type' => 'fixed',
                'discount_value' => 25000,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.offers.index'));

        $this->assertSame('fixed', $offer->fresh()->discount_type);

        $this->actingAs($admin)
            ->delete(route('admin.offers.destroy', $offer))
            ->assertRedirect(route('admin.offers.index'));

        $this->assertDatabaseMissing('promotional_offers', ['id' => $offer->id]);
    }

    public function test_admin_can_manage_banners_faqs_and_pages(): void
    {
        $initialStaticPage = StaticPage::query()->count();
        $initialFaq = Faq::query()->count();
        $initialHomepageBanner = HomepageBanner::query()->count();
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('admin.banners.store'), [
                'title' => 'Talk to a lawyer now',
                'subtitle' => 'Instant legal advice',
                'image_url' => 'https://example.test/banner.jpg',
                'placement' => 'home',
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.banners.index'));

        $this->assertDatabaseHas('homepage_banners', ['title' => 'Talk to a lawyer now', 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('admin.faqs.store'), [
                'question' => 'How do I book a consultation?',
                'answer' => 'Choose a lawyer and a time slot.',
                'category' => 'general',
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.faqs.index'));

        $this->assertDatabaseHas('faqs', ['question' => 'How do I book a consultation?', 'is_active' => true]);

        $this->actingAs($admin)
            ->post(route('admin.pages.store'), [
                'slug' => 'terms-of-service',
                'title' => 'Terms of service',
                'body' => 'These are the terms.',
                'meta_title' => 'Terms',
                'is_published' => 1,
            ])
            ->assertRedirect(route('admin.pages.index'));

        $this->assertDatabaseHas('static_pages', ['slug' => 'terms-of-service', 'is_published' => true]);

        $this->assertSame($initialHomepageBanner + 1, HomepageBanner::query()->count());
        $this->assertSame($initialFaq + 1, Faq::query()->count());
        $this->assertSame($initialStaticPage + 1, StaticPage::query()->count());
    }

    public function test_content_validation_rejects_duplicate_codes_and_invalid_discounts(): void
    {
        $admin = $this->adminUser();

        PromotionalOffer::query()->create([
            'code' => 'EXISTING',
            'title' => 'Existing offer',
            'discount_type' => 'percent',
            'discount_value' => 500,
            'min_order_minor' => 0,
            'per_user_limit' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.offers.store'), [
                'code' => 'EXISTING',
                'title' => 'Duplicate offer',
                'discount_type' => 'percent',
                'discount_value' => -5,
            ])
            ->assertSessionHasErrors(['code', 'discount_value']);

        $this->actingAs($admin)
            ->post(route('admin.banners.store'), [
                'title' => 'Missing image',
                'placement' => 'home',
            ])
            ->assertSessionHasErrors('image_url');
    }
}
