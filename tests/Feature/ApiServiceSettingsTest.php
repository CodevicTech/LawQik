<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ApiServiceSetting;
use App\Models\AuditLog;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Crypt;

class ApiServiceSettingsTest extends AdminTestCase
{
    public function test_admin_can_view_grouped_api_settings_without_exposing_secrets(): void
    {
        $admin = $this->adminUser();

        ApiServiceSetting::query()->updateOrCreate(
            ['key' => 'ai.api_key'],
            [
                'group' => 'ai',
                'label' => 'AI consulting API key',
                'is_secret' => true,
                'secret_enc' => Crypt::encryptString('super-secret-key'),
            ],
        );

        $this->actingAs($admin)
            ->get(route('admin.api-settings.index'))
            ->assertOk()
            ->assertSee('API settings')
            ->assertSee('AI consulting API key')
            ->assertSee('SMTP host')
            ->assertSee('Google client ID')
            ->assertSee('Payment currency')
            ->assertDontSee('super-secret-key');
    }

    public function test_admin_can_save_encrypted_secrets_and_runtime_overrides(): void
    {
        $admin = $this->adminUser();

        $this->actingAs($admin)
            ->put(route('admin.api-settings.update'), [
                'settings' => [
                    'ai' => [
                        'api_key' => 'sk-admin-entered-key',
                        'model' => 'legal-test-model',
                    ],
                    'smtp' => [
                        'host' => 'smtp.example.test',
                        'password' => 'smtp-secret-value',
                    ],
                    'object_cloud' => [
                        'url' => 'https://objects.example.test/assets',
                    ],
                ],
            ])
            ->assertRedirect();

        $apiKey = ApiServiceSetting::query()->where('key', 'ai.api_key')->firstOrFail();
        $smtpPassword = ApiServiceSetting::query()->where('key', 'smtp.password')->firstOrFail();

        $this->assertSame('sk-admin-entered-key', Crypt::decryptString((string) $apiKey->secret_enc));
        $this->assertSame('smtp-secret-value', Crypt::decryptString((string) $smtpPassword->secret_enc));
        $this->assertStringNotContainsString('sk-admin-entered-key', (string) $apiKey->secret_enc);
        $this->assertSame('legal-test-model', config('ai.model'));
        $this->assertSame('sk-admin-entered-key', config('ai.api_key'));
        $this->assertSame('smtp.example.test', config('mail.mailers.smtp.host'));
        $this->assertSame('https://objects.example.test/assets', config('filesystems.disks.object.url'));

        $audit = AuditLog::query()->where('action', 'api_service_setting.updated')->firstOrFail();
        $serialized = json_encode(['before' => $audit->before, 'after' => $audit->after], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('sk-admin-entered-key', $serialized);
        $this->assertStringNotContainsString('smtp-secret-value', $serialized);

        $this->actingAs($admin)
            ->get(route('admin.api-settings.index'))
            ->assertOk()
            ->assertSee('••••••••')
            ->assertDontSee('sk-admin-entered-key')
            ->assertDontSee('smtp-secret-value');
    }

    public function test_provider_forms_submit_only_their_own_settings(): void
    {
        $response = $this->actingAs($this->adminUser())
            ->get(route('admin.api-settings.index'))
            ->assertOk();

        $html = new DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($html);

        foreach ([
            'google_auth' => ['settings[google][client_id]'],
            'sms' => ['settings[otp][sms_endpoint]'],
            'smtp' => ['settings[smtp][mailer]', 'settings[smtp][host]'],
            'object_cloud' => ['settings[object_cloud][driver]', 'settings[object_cloud][cloudinary_key]'],
            'push' => ['settings[push][delivery]', 'settings[push][firebase_account]'],
            'reverb' => ['settings[push][provider]', 'settings[push][app_secret]'],
        ] as $section => $names) {
            foreach ($names as $name) {
                $this->assertSame(1, (int) $xpath->evaluate("count(//section[@id='$section']/form//*[@name='$name'])"));
                $this->assertSame(1, (int) $xpath->evaluate("count(//form//*[@name='$name'])"));
            }
        }

        $this->assertSame(1, (int) $xpath->evaluate('count(//section[@id="smtp"]//fieldset[@data-provider="smtp"]//*[@name="settings[smtp][password]"])'));
        $this->assertSame(1, (int) $xpath->evaluate('count(//section[@id="object_cloud"]//fieldset[@data-provider="cloudinary"]//*[@name="cloudinary_check"])'));
    }

    public function test_validation_errors_do_not_flash_submitted_secrets(): void
    {
        $this->actingAs($this->adminUser())
            ->from(route('admin.api-settings.index'))
            ->put(route('admin.api-settings.update'), [
                'section' => 'sms',
                'settings' => ['otp' => [
                    'sms_endpoint' => 'http://sms.example.test',
                    'sms_api_key' => 'secret-not-to-be-flashed',
                ]],
            ])
            ->assertSessionHasErrors('settings.otp.sms_endpoint')
            ->assertSessionHas('_old_input.section', 'sms')
            ->assertSessionMissing('_old_input.settings.otp.sms_api_key');
    }

    public function test_non_admin_users_cannot_open_or_update_api_settings(): void
    {
        $staff = $this->staffUser();
        $this->actingAs($staff)->get(route('admin.api-settings.index'))->assertForbidden();
        $this->actingAs($staff)->put(route('admin.api-settings.update'), [
            'settings' => ['ai' => ['api_key' => 'leaked']],
        ])->assertForbidden();

        $customer = $this->userWithRoles(['customer']);
        $this->actingAs($customer)->get(route('admin.api-settings.index'))->assertForbidden();
    }
}
