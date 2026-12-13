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

        $this->settings->update($values, $request->user());

        return back()->with('success', 'API service settings saved. Secret values remain masked.');
    }
}
