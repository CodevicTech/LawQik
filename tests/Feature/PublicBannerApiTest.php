<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\HomepageBanner;
use Tests\TestCase;

class PublicBannerApiTest extends TestCase
{
    public function test_public_endpoint_returns_only_active_banners_in_admin_order(): void
    {
        HomepageBanner::query()->create([
            'title' => 'Second poster',
            'image_url' => 'https://example.test/second.jpg',
            'placement' => 'home',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        HomepageBanner::query()->create([
            'title' => 'First poster',
            'subtitle' => 'Speak to an advocate',
            'image_url' => 'https://example.test/first.jpg',
            'link_url' => 'https://example.test/consult',
            'placement' => 'home',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        HomepageBanner::query()->create([
            'title' => 'Inactive poster',
            'image_url' => 'https://example.test/inactive.jpg',
            'placement' => 'home',
            'sort_order' => 0,
            'is_active' => false,
        ]);
        HomepageBanner::query()->create([
            'title' => 'Future poster',
            'image_url' => 'https://example.test/future.jpg',
            'placement' => 'home',
            'sort_order' => 0,
            'is_active' => true,
            'starts_at' => now()->addDay(),
        ]);
        HomepageBanner::query()->create([
            'title' => 'Expired poster',
            'image_url' => 'https://example.test/expired.jpg',
            'placement' => 'home',
            'sort_order' => 0,
            'is_active' => true,
            'ends_at' => now()->subDay(),
        ]);
        HomepageBanner::query()->create([
            'title' => 'Checkout poster',
            'image_url' => 'https://example.test/checkout.jpg',
            'placement' => 'checkout',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/banners')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.title', 'First poster')
            ->assertJsonPath('data.0.subtitle', 'Speak to an advocate')
            ->assertJsonPath('data.0.link_url', 'https://example.test/consult')
            ->assertJsonPath('data.1.title', 'Second poster');
    }

    public function test_banner_endpoint_honors_placement_and_rejects_invalid_placements(): void
    {
        HomepageBanner::query()->create([
            'title' => 'Checkout poster',
            'image_url' => 'https://example.test/checkout.jpg',
            'placement' => 'checkout',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/banners?placement=checkout')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Checkout poster');

        $this->getJson('/api/v1/banners?placement=unknown')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }
}
