<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // Legacy admin clients sent whole percentages in basis points.
        if ($this->route('resource') === 'offers' && $this->input('discount_type') === 'percent' && ! $this->has('whole_percent') && $this->integer('discount_value') > 100 && $this->integer('discount_value') % 100 === 0) {
            $this->merge(['discount_value' => intdiv($this->integer('discount_value'), 100)]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $record = $this->route('record');

        return match ($this->route('resource')) {
            'offers' => [
                'recipient_email' => ['sometimes', 'nullable', 'email', 'max:255'],
                'code' => ['required', 'string', 'max:40', Rule::unique('promotional_offers', 'code')->ignore($record)],
                'title' => ['required', 'string', 'max:150'],
                'description' => ['sometimes', 'nullable', 'string'],
                'discount_type' => ['required', 'in:percent,fixed'],
                'discount_value' => ['required', 'integer', 'min:0', Rule::when($this->input('discount_type') === 'percent', 'max:100')],
                'max_discount_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
                'min_order_minor' => ['sometimes', 'integer', 'min:0'],
                'usage_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
                'per_user_limit' => ['sometimes', 'integer', 'min:1'],
                'starts_at' => ['sometimes', 'nullable', 'date'],
                'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
                'is_active' => ['sometimes', 'boolean'],
                'applies_to_service' => ['sometimes', 'in:all,consultation,written_advice,document_analysis,drafting,ai_credits'],
                'category_id' => ['sometimes', 'nullable', 'integer', 'exists:expertise_categories,id'],
                'first_purchase_only' => ['sometimes', 'boolean'],
                'minimum_quantity' => ['sometimes', 'integer', 'min:1'],
                'combinable' => ['sometimes', 'boolean'],
                'campaign_budget_minor' => ['sometimes', 'nullable', 'integer', 'min:0'],
                'customer_group' => ['sometimes', 'in:all,new,returning'],
                'metadata' => ['sometimes', 'nullable', 'array'],
            ],
            'banners' => [
                'title' => ['required', 'string', 'max:150'],
                'subtitle' => ['sometimes', 'nullable', 'string', 'max:255'],
                'image_file' => ['sometimes', 'nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
                'image_url' => ['required_without:image_file', 'nullable', 'string', 'max:500'],
                'link_url' => ['sometimes', 'nullable', 'string', 'max:500'],
                'placement' => ['required', 'string', 'max:40'],
                'sort_order' => ['sometimes', 'integer', 'min:0'],
                'starts_at' => ['sometimes', 'nullable', 'date'],
                'ends_at' => ['sometimes', 'nullable', 'date', 'after:starts_at'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'sources' => [
                'title' => ['required', 'string', 'max:200'],
                'url' => ['required', 'string', 'max:500', 'regex:/^https:\/\//'],
                'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'language' => ['required', 'in:en,hi'],
                'citation' => ['sometimes', 'nullable', 'string', 'max:200'],
                'sort_order' => ['sometimes', 'integer', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'faqs' => [
                'question' => ['required', 'string', 'max:500'],
                'answer' => ['required', 'string'],
                'category' => ['required', 'string', 'max:80'],
                'sort_order' => ['sometimes', 'integer', 'min:0'],
                'is_active' => ['sometimes', 'boolean'],
            ],
            'pages' => [
                'slug' => ['required', 'string', 'max:120', Rule::unique('static_pages', 'slug')->ignore($record)],
                'title' => ['required', 'string', 'max:200'],
                'body' => ['required', 'string'],
                'meta_title' => ['sometimes', 'nullable', 'string', 'max:200'],
                'meta_description' => ['sometimes', 'nullable', 'string', 'max:320'],
                'is_published' => ['sometimes', 'boolean'],
            ],
            default => abort(404),
        };
    }
}
