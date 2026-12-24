<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\HomepageBanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BannerImageUploadTest extends AdminTestCase
{
    protected function tearDown(): void
    {
        if (config('filesystems.disks.object.root') === storage_path('framework/testing/object-banner-test') && Storage::disk('object')->exists('banners')) {
            Storage::disk('object')->deleteDirectory('banners');
        }

        parent::tearDown();
    }

    public function test_admin_banner_upload_uses_object_api_setting_and_is_exposed_publicly(): void
    {
        $admin = $this->adminUser();
        $root = storage_path('framework/testing/object-banner-test');

        $this->actingAs($admin)
            ->put(route('admin.api-settings.update'), [
                'settings' => [
                    'object_cloud' => [
                        'driver' => 'local',
                        'root' => $root,
                        'url' => 'https://cdn.example.test/object',
                    ],
                ],
            ])
            ->assertRedirect();

        $this->assertSame($root, config('filesystems.disks.object.root'));
        $this->assertSame('https://cdn.example.test/object', config('filesystems.disks.object.url'));

        $this->actingAs($admin)
            ->post(route('admin.banners.store'), [
                'title' => 'Home banner',
                'subtitle' => 'Legal help when you need it',
                'image_file' => UploadedFile::fake()->createWithContent('banner.jpg', $this->jpegContent()),
                'link_url' => 'https://example.test/legal-help',
                'placement' => 'home',
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.banners.index'));

        $banner = HomepageBanner::query()->where('link_url', 'https://example.test/legal-help')->firstOrFail();
        $this->assertStringStartsWith('https://cdn.example.test/object/banners/', $banner->image_url);
        Storage::disk('object')->assertExists('banners/'.basename((string) $banner->image_url));

        $this->assertDatabaseHas('audit_logs', ['action' => 'banner.image.uploaded']);
        $audit = AuditLog::query()->where('action', 'banner.image.uploaded')->firstOrFail();
        $this->assertSame($banner->image_url, $audit->after['url']);

        $this->getJson('/api/v1/banners')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['image_url' => $banner->image_url, 'link_url' => 'https://example.test/legal-help']);
    }

    public function test_banner_upload_rejects_non_image_files(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->post(route('admin.banners.store'), [
                'title' => 'Invalid banner',
                'image_file' => UploadedFile::fake()->createWithContent('banner.txt', Str::random(20)),
                'placement' => 'home',
                'sort_order' => 1,
                'is_active' => 1,
            ])
            ->assertSessionHasErrors('image_file');

        $this->assertDatabaseMissing('homepage_banners', ['title' => 'Invalid banner']);
    }

    private function jpegContent(): string
    {
        return base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwcJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPDs0NDT/wAALCAABAAEBAREA/8QAFAABAQAAAAAAAAAAAAAAAAAAAAv/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAwDAQACEQMRAD8AmAA//9k=', true);
    }
}
