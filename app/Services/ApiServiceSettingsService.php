<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\ApiServiceSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Resend;
use Symfony\Component\Mailer\Bridge\Postmark\Transport\PostmarkTransportFactory;
use Throwable;

class ApiServiceSettingsService
{
    public function __construct(private readonly AuditService $auditService) {}

    /**
     * Definition keys are stable storage keys. The config path is the runtime
     * override target; null means the value is consumed directly by a service.
     *
     * @return array<string, array<string, mixed>>
     */
    public function definitions(): array
    {
        $mailers = ['smtp', 'log'];
        if (class_exists(PostmarkTransportFactory::class)) {
            $mailers[] = 'postmark';
        }
        if (class_exists(Resend::class)) {
            $mailers[] = 'resend';
        }

        return [
            'smtp.mailer' => ['group' => 'smtp', 'label' => 'Mail transport', 'secret' => false, 'description' => 'Select an installed email transport.', 'config' => 'mail.default', 'default' => config('mail.default'), 'options' => $mailers],
            'smtp.host' => ['group' => 'smtp', 'label' => 'SMTP host', 'secret' => false, 'description' => 'Mail server hostname.', 'config' => 'mail.mailers.smtp.host', 'default' => config('mail.mailers.smtp.host')],
            'smtp.port' => ['group' => 'smtp', 'label' => 'SMTP port', 'secret' => false, 'description' => 'Mail server port.', 'config' => 'mail.mailers.smtp.port', 'default' => config('mail.mailers.smtp.port')],
            'smtp.username' => ['group' => 'smtp', 'label' => 'SMTP username', 'secret' => false, 'description' => 'Mail server username.', 'config' => 'mail.mailers.smtp.username', 'default' => config('mail.mailers.smtp.username')],
            'smtp.password' => ['group' => 'smtp', 'label' => 'SMTP password', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'mail.mailers.smtp.password', 'default' => null],
            'smtp.encryption' => ['group' => 'smtp', 'label' => 'SMTP encryption', 'secret' => false, 'description' => 'SMTP with STARTTLS or implicit TLS.', 'config' => 'mail.mailers.smtp.scheme', 'default' => config('mail.mailers.smtp.scheme'), 'options' => ['smtp', 'smtps']],
            'smtp.from_address' => ['group' => 'smtp', 'label' => 'From address', 'secret' => false, 'description' => 'Default sender address.', 'config' => 'mail.from.address', 'default' => config('mail.from.address')],
            'smtp.from_name' => ['group' => 'smtp', 'label' => 'From name', 'secret' => false, 'description' => 'Default sender name.', 'config' => 'mail.from.name', 'default' => config('mail.from.name')],
            'ai.provider' => ['group' => 'ai', 'label' => 'AI consulting provider', 'secret' => false, 'description' => 'Use openai_compatible for OpenAI. The app and website use these same settings.', 'config' => 'ai.provider', 'default' => config('ai.provider')],
            'ai.base_url' => ['group' => 'ai', 'label' => 'AI API base URL', 'secret' => false, 'description' => 'For OpenAI use https://api.openai.com/v1. LawQik adds the endpoint automatically.', 'config' => 'ai.base_url', 'default' => config('ai.base_url')],
            'ai.api_key' => ['group' => 'ai', 'label' => 'AI consulting API key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'ai.api_key', 'default' => null],
            'ai.model' => ['group' => 'ai', 'label' => 'AI model', 'secret' => false, 'description' => 'Model used for AI consulting.', 'config' => 'ai.model', 'default' => config('ai.model')],
            'object_cloud.driver' => ['group' => 'object_cloud', 'label' => 'File storage driver', 'secret' => false, 'description' => 'Cloudinary stores new public images and encrypted private files. Local and S3 retain their existing behavior.', 'config' => 'services.cloudinary.driver', 'default' => config('filesystems.disks.object.driver', 'local'), 'options' => class_exists(AwsS3V3Adapter::class) ? ['local', 's3', 'cloudinary'] : ['local', 'cloudinary']],
            'object_cloud.cloudinary_cloud' => ['group' => 'object_cloud', 'label' => 'Cloudinary cloud name', 'secret' => false, 'description' => 'Use the cloud name from your Cloudinary product environment.', 'config' => 'services.cloudinary.cloud', 'default' => null],
            'object_cloud.cloudinary_key' => ['group' => 'object_cloud', 'label' => 'Cloudinary API key', 'secret' => true, 'description' => 'Encrypted on save. Leave blank to retain the saved key.', 'config' => 'services.cloudinary.key', 'default' => null],
            'object_cloud.cloudinary_secret' => ['group' => 'object_cloud', 'label' => 'Cloudinary API secret', 'secret' => true, 'description' => 'Encrypted on save. Never place this secret in either app.', 'config' => 'services.cloudinary.secret', 'default' => null],
            'object_cloud.root' => ['group' => 'object_cloud', 'label' => 'Local object root', 'secret' => false, 'description' => 'Storage path when the local driver is selected.', 'config' => null, 'default' => storage_path('app/public/object')],
            'object_cloud.key' => ['group' => 'object_cloud', 'label' => 'Object cloud key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'filesystems.disks.s3.key', 'default' => null],
            'object_cloud.secret' => ['group' => 'object_cloud', 'label' => 'Object cloud secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'filesystems.disks.s3.secret', 'default' => null],
            'object_cloud.region' => ['group' => 'object_cloud', 'label' => 'Object cloud region', 'secret' => false, 'description' => 'S3-compatible region.', 'config' => 'filesystems.disks.s3.region', 'default' => config('filesystems.disks.s3.region')],
            'object_cloud.bucket' => ['group' => 'object_cloud', 'label' => 'Object cloud bucket', 'secret' => false, 'description' => 'Bucket used for API uploads and push-button assets.', 'config' => 'filesystems.disks.s3.bucket', 'default' => config('filesystems.disks.s3.bucket')],
            'object_cloud.url' => ['group' => 'object_cloud', 'label' => 'Object cloud public URL', 'secret' => false, 'description' => 'Base URL used when building public upload URLs.', 'config' => 'filesystems.disks.object.url', 'default' => config('filesystems.disks.object.url')],
            'object_cloud.endpoint' => ['group' => 'object_cloud', 'label' => 'Object cloud endpoint', 'secret' => false, 'description' => 'Optional S3-compatible endpoint.', 'config' => 'filesystems.disks.s3.endpoint', 'default' => config('filesystems.disks.s3.endpoint')],
            'push.provider' => ['group' => 'push', 'label' => 'Broadcast provider', 'secret' => false, 'description' => 'Select Reverb for real-time app events. Log and Null do not broadcast to devices.', 'config' => 'broadcasting.default', 'default' => config('broadcasting.default'), 'options' => array_keys(config('broadcasting.connections', []))],
            'push.app_id' => ['group' => 'push', 'label' => 'Push app ID', 'secret' => false, 'description' => 'Reverb application ID.', 'config' => 'broadcasting.connections.reverb.app_id', 'default' => config('broadcasting.connections.reverb.app_id')],
            'push.app_key' => ['group' => 'push', 'label' => 'Push app key', 'secret' => false, 'description' => 'Client-visible Reverb key.', 'config' => 'broadcasting.connections.reverb.key', 'default' => config('broadcasting.connections.reverb.key')],
            'push.app_secret' => ['group' => 'push', 'label' => 'Push app secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'broadcasting.connections.reverb.secret', 'default' => null],
            'push.host' => ['group' => 'push', 'label' => 'Push host', 'secret' => false, 'description' => 'Broadcast server host.', 'config' => 'broadcasting.connections.reverb.options.host', 'default' => config('broadcasting.connections.reverb.options.host')],
            'push.port' => ['group' => 'push', 'label' => 'Push port', 'secret' => false, 'description' => 'Broadcast server port.', 'config' => 'broadcasting.connections.reverb.options.port', 'default' => config('broadcasting.connections.reverb.options.port')],
            'push.scheme' => ['group' => 'push', 'label' => 'Push scheme', 'secret' => false, 'description' => 'http or https.', 'config' => 'broadcasting.connections.reverb.options.scheme', 'default' => config('broadcasting.connections.reverb.options.scheme'), 'options' => ['http', 'https']],
            'push.delivery' => ['group' => 'push', 'label' => 'Mobile push delivery', 'secret' => false, 'description' => 'Enable after entering Firebase credentials for both Android apps. In-app updates continue while push is disabled.', 'config' => 'services.fcm.delivery', 'default' => 'disabled', 'options' => ['disabled', 'enabled']],
            'push.android_key' => ['group' => 'push', 'label' => 'Android Firebase API key', 'secret' => false, 'description' => 'Android app setting from Firebase project settings.', 'config' => 'services.fcm.android_key', 'default' => null],
            'push.sender' => ['group' => 'push', 'label' => 'Firebase messaging sender ID', 'secret' => false, 'description' => 'Android app setting from Firebase project settings.', 'config' => 'services.fcm.sender', 'default' => null],
            'push.customer_app' => ['group' => 'push', 'label' => 'Client Android Firebase app ID', 'secret' => false, 'description' => 'Android app setting from Firebase project settings.', 'config' => 'services.fcm.customer_app', 'default' => null],
            'push.lawyer_app' => ['group' => 'push', 'label' => 'Lawyer Android Firebase app ID', 'secret' => false, 'description' => 'Android app setting from Firebase project settings.', 'config' => 'services.fcm.lawyer_app', 'default' => null],
            'push.firebase_project' => ['group' => 'push', 'label' => 'Firebase project ID', 'secret' => false, 'description' => 'Project shared by both registered Android apps.', 'config' => 'services.fcm.project', 'default' => config('services.fcm.project')],
            'push.firebase_account' => ['group' => 'push', 'label' => 'Firebase service account JSON', 'secret' => true, 'description' => 'Server credentials for FCM HTTP v1. Paste the complete service account JSON.', 'config' => 'services.fcm.account', 'default' => null],
            'push.fcm_server_key' => ['group' => 'push', 'label' => 'Legacy FCM server key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'services.fcm.server_key', 'default' => null],
            'google.client_id' => ['group' => 'google_auth', 'label' => 'Google client ID', 'secret' => false, 'description' => 'OAuth client ID.', 'config' => 'services.google.client_id', 'default' => config('services.google.client_id')],
            'google.client_secret' => ['group' => 'google_auth', 'label' => 'Google client secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'services.google.client_secret', 'default' => null],
            'google.redirect_uri' => ['group' => 'google_auth', 'label' => 'Google redirect URI', 'secret' => false, 'description' => 'OAuth callback URL.', 'config' => 'services.google.redirect', 'default' => config('services.google.redirect')],
            'payments.default_gateway' => ['group' => 'payments', 'label' => 'Default payment gateway', 'secret' => false, 'description' => 'Choose Cashfree, Razorpay or Stripe. Manual simulates payments.', 'config' => 'payment.default_gateway', 'default' => config('payment.default_gateway'), 'options' => ['stripe', 'razorpay', 'cashfree', 'manual']],
            'payments.currency' => ['group' => 'payments', 'label' => 'Payment currency', 'secret' => false, 'description' => 'Three-letter currency code.', 'config' => 'payment.currency', 'default' => config('payment.currency')],
            'payments.cashfree_mode' => ['group' => 'payments', 'label' => 'Cashfree environment', 'secret' => false, 'description' => 'Use production with live credentials. Sandbox is for test deployments only.', 'config' => 'payment.gateways.cashfree.mode', 'default' => config('payment.gateways.cashfree.mode'), 'options' => ['sandbox', 'production']],
            'payments.cashfree_app_id' => ['group' => 'payments', 'label' => 'Cashfree App ID', 'secret' => false, 'description' => 'Payment Gateway App ID from your Cashfree dashboard.', 'config' => 'payment.gateways.cashfree.app_id', 'default' => config('payment.gateways.cashfree.app_id')],
            'payments.cashfree_secret' => ['group' => 'payments', 'label' => 'Cashfree Secret Key', 'secret' => true, 'description' => 'Encrypted on save. Leave blank to keep the existing secret.', 'config' => 'payment.gateways.cashfree.secret', 'default' => null],
            'payments.stripe_key' => ['group' => 'payments', 'label' => 'Stripe secret key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'payment.gateways.stripe.key', 'default' => null],
            'payments.stripe_webhook_secret' => ['group' => 'payments', 'label' => 'Stripe webhook secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'payment.gateways.stripe.webhook_secret', 'default' => null],
            'payments.razorpay_key_id' => ['group' => 'payments', 'label' => 'Razorpay key ID', 'secret' => false, 'description' => 'Public Razorpay key ID.', 'config' => 'payment.gateways.razorpay.key_id', 'default' => config('payment.gateways.razorpay.key_id')],
            'payments.razorpay_key_secret' => ['group' => 'payments', 'label' => 'Razorpay key secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'payment.gateways.razorpay.key_secret', 'default' => null],
            'payments.razorpay_webhook_secret' => ['group' => 'payments', 'label' => 'Razorpay webhook secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'payment.gateways.razorpay.webhook_secret', 'default' => null],
            'document_extraction.url' => ['group' => 'other', 'label' => 'Document extraction URL', 'secret' => false, 'description' => 'External document-analysis API endpoint.', 'config' => 'document_analysis.extraction_url', 'default' => config('document_analysis.extraction_url')],
            'document_extraction.api_key' => ['group' => 'other', 'label' => 'Document extraction API key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'document_analysis.extraction_api_key', 'default' => null],
            'webrtc.turn_url' => ['group' => 'other', 'label' => 'TURN URL', 'secret' => false, 'description' => 'WebRTC TURN endpoint.', 'config' => 'webrtc.turn_url', 'default' => config('webrtc.turn_url')],
            'webrtc.turn_secret' => ['group' => 'other', 'label' => 'TURN secret', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'webrtc.turn_secret', 'default' => null],
            'otp.sms_endpoint' => ['group' => 'other', 'label' => 'SMS gateway HTTPS URL', 'secret' => false, 'description' => 'Receives a JSON POST with to and message fields, using the SMS API key as a bearer token.', 'config' => 'services.otp.sms_endpoint', 'default' => config('services.otp.sms_endpoint')],
            'otp.sms_api_key' => ['group' => 'other', 'label' => 'OTP SMS API key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'services.otp.sms_api_key', 'default' => null],
            'mail.postmark_key' => ['group' => 'other', 'label' => 'Postmark API key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'services.postmark.key', 'default' => null],
            'mail.resend_key' => ['group' => 'other', 'label' => 'Resend API key', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'services.resend.key', 'default' => null],
            'integrations.slack_token' => ['group' => 'other', 'label' => 'Slack bot token', 'secret' => true, 'description' => 'Stored encrypted. Leave blank to keep the existing value.', 'config' => 'services.slack.notifications.bot_user_oauth_token', 'default' => null],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function grouped(): Collection
    {
        $settings = ApiServiceSetting::query()->get()->keyBy('key');

        return collect($this->definitions())
            ->map(function (array $definition, string $key) use ($settings): array {
                /** @var ApiServiceSetting|null $setting */
                $setting = $settings->get($key);
                $definition['key'] = $key;
                $definition['field'] = substr($key, strpos($key, '.') + 1);
                $definition['configured'] = $setting !== null && (
                    $setting->secret_enc !== null || $this->hasValue($setting->value)
                );
                $definition['display_value'] = $definition['secret']
                    ? ($setting?->secret_enc !== null ? '••••••••' : '')
                    : $this->displayValue($setting?->value ?? $definition['default']);

                return $definition;
            })
            ->groupBy(fn (array $setting) => str_starts_with($setting['key'], 'otp.') ? 'sms' : $setting['group']);
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<string, mixed>
     */
    public function values(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $definitions = $this->definitions();
        $records = ApiServiceSetting::query()->whereIn('key', $keys)->get()->keyBy('key');
        $values = [];

        foreach ($keys as $key) {
            $definition = $definitions[$key] ?? null;
            if ($definition === null) {
                continue;
            }

            /** @var ApiServiceSetting|null $setting */
            $setting = $records->get($key);
            $value = $definition['secret']
                ? $this->decrypt($setting?->secret_enc)
                : $this->scalarValue($setting?->value ?? $definition['default']);

            if ($value !== null && $value !== '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    public function value(string $key, mixed $default = null): mixed
    {
        return $this->values([$key])[$key] ?? $default;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function update(array $values, User $actor): void
    {
        $definitions = $this->definitions();
        $before = [];
        $after = [];
        $changed = false;

        foreach ($values as $key => $value) {
            $definition = $definitions[$key] ?? null;
            if ($definition === null) {
                throw ApiException::validation('Unknown API service setting.', ['settings' => ['Unsupported setting: '.$key]]);
            }

            /** @var ApiServiceSetting $setting */
            $setting = ApiServiceSetting::query()->firstOrNew(['key' => $key]);
            $isNew = ! $setting->exists;
            $wasConfigured = $isNew
                ? false
                : ($definition['secret']
                    ? $setting->secret_enc !== null
                    : $this->hasValue($setting->value));

            $before[$key] = $definition['secret']
                ? ($wasConfigured ? 'configured' : 'empty')
                : $this->displayValue($setting->value);

            $setting->fill([
                'group' => $definition['group'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'is_secret' => (bool) $definition['secret'],
                'is_public' => false,
                'updated_by' => $actor->id,
            ]);

            if ($definition['secret']) {
                $submitted = is_string($value) ? trim($value) : '';
                if ($submitted !== '') {
                    $setting->secret_enc = Crypt::encryptString($submitted);
                }
            } else {
                $setting->value = is_array($value) ? $value : ['value' => $value];
            }

            $setting->save();

            $isConfigured = $definition['secret']
                ? $setting->secret_enc !== null
                : $this->hasValue($setting->value);
            $after[$key] = $definition['secret']
                ? ($isConfigured ? 'configured' : 'empty')
                : $this->displayValue($setting->value);

            if ($wasConfigured !== $isConfigured || $before[$key] !== $after[$key]) {
                $changed = true;
            }
        }

        if ($changed) {
            $this->auditService->record(
                'api_service_setting.updated',
                ApiServiceSetting::class,
                null,
                $before,
                $after,
                $actor,
            );
        }

        $this->applyRuntimeOverrides();
    }

    public function applyRuntimeOverrides(): void
    {
        $values = $this->values(array_keys($this->definitions()));

        foreach ($this->definitions() as $key => $definition) {
            $configPath = $definition['config'];
            if (! is_string($configPath) || $configPath === '' || ! array_key_exists($key, $values)) {
                continue;
            }

            $value = $values[$key];
            if ($key === 'smtp.encryption') {
                $value = match ($value) {
                    'tls' => 'smtp',
                    'ssl' => 'smtps',
                    default => $value,
                };
            }
            Config::set($configPath, $value);
        }

        Config::set('filesystems.disks.object', $this->objectDiskConfig($values));
        Storage::forgetDisk('object');
        Config::set('broadcasting.connections.reverb.options.useTLS', Config::get('broadcasting.connections.reverb.options.scheme') === 'https');
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function objectDiskConfig(array $values): array
    {
        $url = rtrim((string) ($values['object_cloud.url'] ?? config('filesystems.disks.object.url')), '/');

        if (($values['object_cloud.driver'] ?? config('filesystems.disks.object.driver', 'local')) === 's3') {
            return [
                'driver' => 's3',
                'key' => $values['object_cloud.key'] ?? config('filesystems.disks.s3.key'),
                'secret' => $values['object_cloud.secret'] ?? config('filesystems.disks.s3.secret'),
                'region' => $values['object_cloud.region'] ?? config('filesystems.disks.s3.region'),
                'bucket' => $values['object_cloud.bucket'] ?? config('filesystems.disks.s3.bucket'),
                'url' => $url,
                'endpoint' => $values['object_cloud.endpoint'] ?? config('filesystems.disks.s3.endpoint'),
                'use_path_style_endpoint' => config('filesystems.disks.s3.use_path_style_endpoint', false),
                'visibility' => 'public',
                'throw' => false,
                'report' => false,
            ];
        }

        return [
            'driver' => 'local',
            'root' => (string) ($values['object_cloud.root'] ?? config('filesystems.disks.object.root', storage_path('app/public/object'))),
            'url' => $url,
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ];
    }

    private function decrypt(?string $encrypted): ?string
    {
        if ($encrypted === null || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (Throwable) {
            return null;
        }
    }

    private function scalarValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value['value'] ?? null;
        }

        return $value;
    }

    private function hasValue(mixed $value): bool
    {
        $scalar = $this->scalarValue($value);

        return $scalar !== null && $scalar !== '';
    }

    private function displayValue(mixed $value): string
    {
        $scalar = $this->scalarValue($value);

        return is_scalar($scalar) ? (string) $scalar : '';
    }
}
