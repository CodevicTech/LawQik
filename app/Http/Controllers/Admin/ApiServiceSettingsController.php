<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateApiServiceSettingsRequest;
use App\Services\ApiServiceSettingsService;
use App\Services\CloudinaryStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ApiServiceSettingsController extends Controller
{
    public function __construct(private readonly ApiServiceSettingsService $settings) {}

    public function index(): View
    {
        return view('admin.api-settings.index', [
            'groups' => $this->settings->grouped(),
        ]);
    }

    public function update(UpdateApiServiceSettingsRequest $request): RedirectResponse
    {
        $request->session()->flash('api_settings_section', $request->input('section'));

        $values = [];

        $settings = $request->validated();
        foreach ($settings['settings'] ?? [] as $group => $fields) {
            if (! is_array($fields)) {
                continue;
            }

            foreach ($fields as $field => $value) {
                $values[$group.'.'.$field] = $value;
            }
        }

        if (isset($settings['settings']['object_cloud'])) {
            $driver = $values['object_cloud.driver'] ?? config('services.cloudinary.driver');
            foreach (['key' => 'API key', 'secret' => 'API secret'] as $field => $label) {
                $input = $values['object_cloud.cloudinary_'.$field] ?? null;
                $effective = filled($input) ? trim($input) : config('services.cloudinary.'.$field);
                if (preg_match('/^[*•●\s]+$/u', (string) $effective) &&
                    (filled($input) || $driver === 'cloudinary' || $request->input('cloudinary_check') === '1')) {
                    return back()->withErrors(['object_cloud' => "The Cloudinary $label contains only masking characters. Use the copy icon beside $label in Cloudinary and paste the actual value here."]);
                }
            }
            if ($driver === 'cloudinary' || $request->input('cloudinary_check') === '1') {
                $original = config('services.cloudinary', []);
                $candidate = $original;
                foreach (['cloud', 'key', 'secret'] as $field) {
                    $value = $values['object_cloud.cloudinary_'.$field] ?? null;
                    if (filled($value)) {
                        $candidate[$field] = trim($value);
                    }
                    if (($field === 'cloud' && array_key_exists('object_cloud.cloudinary_cloud', $values) && ! filled($value)) || empty($candidate[$field])) {
                        return back()->withErrors(['object_cloud' => 'Enter your Cloudinary cloud name, API key and API secret.']);
                    }
                }
                try {
                    config(['services.cloudinary' => $candidate]);
                    $stage = 'connection';
                    app(CloudinaryStorage::class)->check($stage);
                } catch (\Throwable) {
                    return back()->withErrors(['object_cloud' => "Cloudinary test failed during {$stage}. Settings were not changed."]);
                } finally {
                    config(['services.cloudinary' => $original]);
                }
                if ($request->input('cloudinary_check') === '1') {
                    return back()->with('success', 'Cloudinary upload, download and deletion verified. No settings were changed.');
                }
            }
        }
        if (isset($settings['settings']['payments'])) {
            $mode = $values['payments.cashfree_mode'] ?? config('payment.gateways.cashfree.mode');
            if (($values['payments.default_gateway'] ?? config('payment.default_gateway')) === 'cashfree') {
                $appId = array_key_exists('payments.cashfree_app_id', $values) ? $values['payments.cashfree_app_id'] : config('payment.gateways.cashfree.app_id');
                if (! filled($appId) || ! (filled($values['payments.cashfree_secret'] ?? null) || filled(config('payment.gateways.cashfree.secret')))) {
                    return back()->withErrors(['payments' => 'Enter your Cashfree App ID and Secret Key before selecting Cashfree.']);
                }
                if (app()->isProduction() && $mode !== 'production') {
                    return back()->withErrors(['payments' => 'Use live Cashfree credentials and Production mode on the production site.']);
                }
            }
        }
        $this->settings->update($values, $request->user());

        return back()->with('success', 'API service settings saved. Secret values remain masked.');
    }
}
