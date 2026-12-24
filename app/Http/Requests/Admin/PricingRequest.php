<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\ConsultationType;
use App\Services\PricingFloorService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PricingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->route('resource') === 'commission' && is_numeric($this->input('lawyer_share'))) {
            $this->merge(['rate_bps' => 10000 - (int) round(100 * (float) $this->input('lawyer_share'))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Ensure the administrator cannot save a chat price below the configured
     * floor. The same check is enforced by the API and the approval service.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var PricingFloorService $floor */
            $floor = app(PricingFloorService::class);
            $minimum = $floor->minimumMinor();
            $resource = $this->route('resource');

            if ($resource === 'prices' && $this->filled('consultation_type_id') && $this->filled('amount_minor')) {
                $type = ConsultationType::query()->find($this->integer('consultation_type_id'));
                $amount = (int) $this->input('amount_minor');

                if ($type?->code === 'chat' && $amount < $minimum) {
                    $validator->errors()->add('amount_minor', 'The chat price must be at least '.$minimum.' minor units.');
                }
            }

            if ($resource === 'packages' && $this->filled('consultation_type_id') && $this->filled('price_minor')) {
                $type = ConsultationType::query()->find($this->integer('consultation_type_id'));
                $amount = (int) $this->input('price_minor');

                if ($type?->code === 'chat' && $amount < $minimum) {
                    $validator->errors()->add('price_minor', 'The chat price must be at least '.$minimum.' minor units.');
                }
            }
        });
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return match ($this->route('resource')) {
            'types' => [
                'code' => ['required', 'in:chat,voice,video'],
                'name' => ['required', 'string', 'max:150'],
                'description' => ['sometimes', 'nullable', 'string'],
                'default_duration_minutes' => ['required', 'integer', 'in:15,30,45'],
                'billing_mode' => ['required', 'in:fixed_block'],
                'initial_minutes' => ['required', 'integer', 'in:15,30,45'],
                'increment_minutes' => ['sometimes', 'integer', 'in:15,30,45'],
                'grace_minutes' => ['sometimes', 'integer', 'min:0'],
                'sort_order' => ['sometimes', 'integer', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'prices' => array_merge($this->scopeRules(), [
                'consultation_type_id' => ['required', 'integer', 'exists:consultation_types,id'],
                'duration_minutes' => ['required', 'integer', 'in:15,30,45'],
                'amount_minor' => ['required', 'integer', 'min:0'],
                'currency' => ['required', 'string', 'size:3'],
                'effective_from' => ['required', 'date'],
                'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
                'is_active' => ['sometimes', 'boolean'],
            ]),
            'commission' => array_merge($this->scopeRules(), [
                'lawyer_share' => ['sometimes', 'numeric', 'between:0,100'],
                'scope_id' => $this->input('scope_type') === 'lawyer' ? ['required','integer','exists:lawyer_profiles,id'] : ['nullable','integer'],
                'rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
                'fixed_minor' => ['sometimes', 'integer', 'min:0'],
                'cap_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
                'currency' => ['required', 'string', 'size:3'],
                'effective_from' => ['required', 'date'],
                'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
                'is_active' => ['sometimes', 'boolean'],
            ]),
            'taxes' => array_merge($this->scopeRules(['global', 'state', 'category', 'subcategory']), [
                'tax_code' => ['required', 'string', 'max:40'],
                'rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
                'effective_from' => ['required', 'date'],
                'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
                'is_active' => ['sometimes', 'boolean'],
            ]),
            'policies' => array_merge($this->scopeRules(['global', 'category', 'subcategory', 'consultation_type']), [
                'hours_before' => ['required', 'integer', 'min:0'],
                'refund_rate_bps' => ['required', 'integer', 'min:0', 'max:10000'],
                'fee_minor' => ['sometimes', 'integer', 'min:0'],
                'currency' => ['required', 'string', 'size:3'],
                'effective_from' => ['required', 'date'],
                'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
                'is_active' => ['sometimes', 'boolean'],
            ]),
            'packages' => [
                'description' => ['sometimes', 'nullable', 'string', 'max:500'],
                'duration_minutes' => ['required', 'integer', 'in:15,30,45'],
                'price_minor' => ['required', 'integer', 'min:0'],
                'currency' => ['required', 'string', 'size:3'],
                'followup_limit' => ['sometimes', 'nullable', 'integer', 'in:2,3'],
                'includes_written_summary' => ['sometimes', 'boolean'],
                'cancellation_policy_id' => ['sometimes', 'nullable', 'integer', 'exists:cancellation_policies,id'],
                'sort_order' => ['sometimes', 'integer', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
                'consultation_type_id' => [
                    'required',
                    'integer',
                    'exists:consultation_types,id',
                    Rule::unique('consultation_packages', 'consultation_type_id')
                        ->where(fn ($query) => $query->where('duration_minutes', $this->integer('duration_minutes')))
                        ->ignore(
                            $this->route('record'),
                            $this->route('resource') === 'packages' ? 'public_id' : 'id',
                        ),
                ],
            ],
            default => abort(404),
        };
    }

    /**
     * @param  array<int, string>  $scopes
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function scopeRules(array $scopes = ['global', 'category', 'subcategory', 'lawyer']): array
    {
        return [
            'scope_type' => ['required', 'in:'.implode(',', $scopes)],
            'scope_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }
}
