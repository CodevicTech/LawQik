<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CatalogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $resource = $this->route('resource');
        $recordId = $this->route('record');

        return match ($resource) {
            'categories' => $this->categoryRules('expertise_categories', $recordId),
            'subcategories' => array_merge([
                'category_id' => ['required', 'integer', 'exists:expertise_categories,id'],
            ], $this->categoryRules('expertise_subcategories', $recordId)),
            'states' => [
                'country_id' => ['required', 'integer', 'exists:countries,id'],
                'name' => ['required', 'string', 'max:150'],
                'code' => ['sometimes', 'nullable', 'string', 'max:20'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'districts' => [
                'state_id' => ['required', 'integer', 'exists:states,id'],
                'name' => ['required', 'string', 'max:150'],
                'code' => ['sometimes', 'nullable', 'string', 'max:20'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'cities' => [
                'district_id' => ['required', 'integer', 'exists:districts,id'],
                'state_id' => ['required', 'integer', 'exists:states,id'],
                'name' => ['required', 'string', 'max:150'],
                'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            default => abort(404),
        };
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function categoryRules(string $table, mixed $recordId): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:150', 'unique:'.$table.',slug'.($recordId ? ','.$recordId : '')],
            'description' => ['sometimes', 'nullable', 'string'],
            'icon_path' => ['sometimes', 'nullable', 'string', 'max:255'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
