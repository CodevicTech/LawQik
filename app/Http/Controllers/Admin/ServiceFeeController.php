<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\ServiceFee;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServiceFeeController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $serviceType = $request->string('service_type')->toString();

        $fees = ServiceFee::query()
            ->with(['category', 'subcategory'])
            ->when($serviceType !== '', fn ($query) => $query->where('service_type', $serviceType))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('title', 'ilike', '%'.$search.'%')
                    ->orWhere('service_type', 'ilike', '%'.$search.'%');
            }))
            ->orderBy('service_type')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.service-fees.index', [
            'fees' => $fees,
            'search' => $search,
            'serviceType' => $serviceType,
        ]);
    }

    public function create(): View
    {
        return view('admin.service-fees.form', [
            'fee' => null,
            'categories' => ExpertiseCategory::query()->orderBy('name')->pluck('name', 'id'),
            'subcategories' => ExpertiseSubcategory::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        ServiceFee::query()->create($this->normalize($data));

        return redirect()->route('admin.service-fees.index')
            ->with('success', 'Service fee created successfully.');
    }

    public function edit(ServiceFee $serviceFee): View
    {
        return view('admin.service-fees.form', [
            'fee' => $serviceFee,
            'categories' => ExpertiseCategory::query()->orderBy('name')->pluck('name', 'id'),
            'subcategories' => ExpertiseSubcategory::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request, ServiceFee $serviceFee): RedirectResponse
    {
        $data = $this->validated($request);
        $serviceFee->update($this->normalize($data, $serviceFee));

        return redirect()->route('admin.service-fees.index')
            ->with('success', 'Service fee updated successfully.');
    }

    public function destroy(ServiceFee $serviceFee): RedirectResponse
    {
        $serviceFee->update(['is_active' => false]);

        return redirect()->route('admin.service-fees.index')
            ->with('success', 'Service fee deactivated.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'service_type' => ['required', Rule::in(['written_advice', ServiceFee::CUSTOM])],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:expertise_categories,id'],
            'subcategory_id' => ['required_if:service_type,'.ServiceFee::CUSTOM, 'nullable', 'integer', 'exists:expertise_subcategories,id'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'amount_minor' => ['required', 'integer', 'min:0', 'max:100000000'],
            'tax_minor' => ['sometimes', 'integer', 'min:0'],
            'platform_commission_minor' => ['sometimes', 'integer', 'min:0'],
            'lawyer_payout_minor' => ['sometimes', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'followup_limit' => ['exclude_if:service_type,'.ServiceFee::CUSTOM, 'required', 'integer', 'in:2,3'],
            'response_deadline_hours' => ['exclude_if:service_type,'.ServiceFee::CUSTOM, 'required', 'integer', 'min:1', 'max:720'],
            'delivery_deadline_hours' => ['exclude_if:service_type,'.ServiceFee::CUSTOM, 'required', 'integer', 'min:1', 'max:720'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'effective_from' => ['sometimes', 'nullable', 'date'],
            'effective_to' => ['sometimes', 'nullable', 'date', 'after:effective_from'],
            'allow_upload' => ['sometimes', 'boolean'],
            'featured_business' => ['sometimes', 'boolean'],
            'document_drafting' => ['sometimes', 'boolean'],
            'lawyer_percentage' => ['sometimes', 'nullable', 'numeric', 'between:0,100'],
            'fields' => ['sometimes', 'array', 'max:25'],
            'fields.*.label' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
            'fields.*.kind' => ['required', Rule::in(['text', 'description'])],
            'fields.*.required' => ['sometimes', 'boolean'],
            'fields.*.default' => ['nullable', 'string', 'max:500'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data, ?ServiceFee $serviceFee = null): array
    {
        foreach (['effective_from', 'effective_to'] as $field) {
            if (filled($data[$field] ?? null)) {
                $data[$field] = CarbonImmutable::parse($data[$field], 'Asia/Kolkata')->utc();
            }
        }

        foreach (['category_id', 'subcategory_id', 'effective_from', 'effective_to'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        $data['tax_minor'] = (int) ($data['tax_minor'] ?? 0);
        $data['amount_minor'] = (int) $data['amount_minor'];
        $data['total_minor'] = $data['amount_minor'] + $data['tax_minor'];
        $data['platform_commission_minor'] = (int) ($data['platform_commission_minor'] ?? 0);
        $data['lawyer_payout_minor'] = (int) ($data['lawyer_payout_minor'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        if ($data['service_type'] === ServiceFee::CUSTOM) {
            $drafting = (bool) ($data['document_drafting'] ?? data_get($serviceFee?->metadata, 'document_drafting', false));
            $lawyerPercentage = $data['lawyer_percentage'] ?? data_get($serviceFee?->metadata, 'lawyer_percentage', 80);
            if ($drafting) {
                $payout = (int) round($data['amount_minor'] * (float) $lawyerPercentage / 100);
                $data['platform_commission_minor'] = $data['amount_minor'] - $payout;
            }
            if ($data['total_minor'] < 1 || $data['platform_commission_minor'] > $data['amount_minor'] || strtoupper($data['currency']) !== 'INR') {
                throw ValidationException::withMessages(['amount_minor' => 'Set a positive INR total and keep commission within the pre-tax price.']);
            }
            $data['currency'] = 'INR';
            $data['category_id'] = ExpertiseSubcategory::query()->findOrFail($data['subcategory_id'])->category_id;
            $data['lawyer_payout_minor'] = $data['amount_minor'] - $data['platform_commission_minor'];
            $data['metadata'] = [
                'allow_upload' => (bool) ($data['allow_upload'] ?? false),
                'featured_business' => ! $drafting && (bool) ($data['featured_business'] ?? data_get($serviceFee?->metadata, 'featured_business', false)),
                'document_drafting' => $drafting,
                'lawyer_percentage' => $drafting ? (float) $lawyerPercentage : null,
                'fields' => array_values(array_map(fn (array $field) => [
                    ...$field, 'required' => (bool) ($field['required'] ?? false),
                ], $data['fields'] ?? [])),
            ];
        }
        unset($data['fields'], $data['allow_upload'], $data['featured_business'], $data['document_drafting'], $data['lawyer_percentage']);

        return $data;
    }
}
