<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateApiServiceSettingsRequest;
use App\Services\ApiServiceSettingsService;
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
