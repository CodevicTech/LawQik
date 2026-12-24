<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\ApiServiceSettingsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApiServiceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ApiServiceSettingsService $service */
        $service = app(ApiServiceSettingsService::class);
        $rules = [];

        foreach ($service->definitions() as $key => $definition) {
            $attribute = 'settings.'.$key;
            $rules[$attribute] = $definition['secret'] === true
                ? ['sometimes', 'nullable', 'string', 'max:4000']
                : ['sometimes', 'nullable', 'string', 'max:2000'];
        }

        $rules['settings.object_cloud.driver'] = ['sometimes', 'nullable', Rule::in($service->definitions()['object_cloud.driver']['options'])];
        $rules['settings.object_cloud.cloudinary_cloud'] = ['sometimes', 'nullable', 'regex:/^[a-zA-Z0-9_-]{1,128}$/D'];
        $rules['settings.otp.sms_endpoint'] = ['sometimes', 'nullable', 'url:https', 'max:2000'];

        $rules['settings.push.firebase_project'] = ['sometimes', 'nullable', 'regex:/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/'];
        $rules['settings.push.firebase_account'] = ['sometimes', 'nullable', 'json', 'max:16000'];
        $rules['settings.push.delivery'] = ['sometimes', 'required', Rule::in(['disabled', 'enabled'])];

        $rules['settings.payments.default_gateway'] = ['sometimes', 'required', Rule::in($service->definitions()['payments.default_gateway']['options'])];
        $rules['settings.payments.cashfree_mode'] = ['sometimes', 'required', Rule::in(['production', 'sandbox'])];

        return $rules;
    }
}
