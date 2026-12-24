<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Services\ApiServiceSettingsService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateApiServiceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function failedValidation(Validator $validator): void
    {
        $secretFields = [];
        foreach (app(ApiServiceSettingsService::class)->definitions() as $key => $definition) {
            if ($definition['secret']) {
                $secretFields[] = 'settings.'.$key;
            }
        }

        $handler = app(ExceptionHandler::class);
        if ($handler instanceof Handler) {
            $handler->dontFlash($secretFields);
        }

        parent::failedValidation($validator);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $definitions = app(ApiServiceSettingsService::class)->definitions();
        $rules = [];

        foreach ($definitions as $key => $definition) {
            $attribute = 'settings.'.$key;
            $rules[$attribute] = $definition['secret'] === true
                ? ['sometimes', 'nullable', 'string', 'max:4000']
                : ['sometimes', 'nullable', 'string', 'max:2000'];
        }

        $rules['settings.object_cloud.driver'] = ['sometimes', 'nullable', Rule::in($definitions['object_cloud.driver']['options'])];
        $rules['settings.smtp.mailer'] = ['sometimes', 'required', Rule::notIn(array_diff(['postmark', 'resend'], $definitions['smtp.mailer']['options']))];
        $rules['settings.object_cloud.cloudinary_cloud'] = ['sometimes', 'nullable', 'regex:/^[a-zA-Z0-9_-]{1,128}$/D'];
        $rules['settings.otp.sms_endpoint'] = ['sometimes', 'nullable', 'url:https', 'max:2000'];

        $rules['settings.push.firebase_project'] = ['sometimes', 'nullable', 'regex:/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/'];
        $rules['settings.push.firebase_account'] = ['sometimes', 'nullable', 'json', 'max:16000'];
        $rules['settings.push.delivery'] = ['sometimes', 'required', Rule::in(['disabled', 'enabled'])];

        $rules['settings.payments.default_gateway'] = ['sometimes', 'required', Rule::in($definitions['payments.default_gateway']['options'])];
        $rules['settings.payments.cashfree_mode'] = ['sometimes', 'required', Rule::in(['production', 'sandbox'])];

        return $rules;
    }
}
