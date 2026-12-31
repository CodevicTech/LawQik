<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PricingRequest;
use App\Http\Requests\Admin\UpdatePricingFloorRequest;
use App\Models\CancellationPolicy;
use App\Models\CommissionRule;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\ExpertiseCategory;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\PriceRule;
use App\Models\State;
use App\Models\TaxRule;
use App\Services\AuditService;
use App\Services\PricingFloorService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PricingController extends Controller
{
    private const BASE_MODES = ['chat' => 'Chat', 'voice' => 'Audio call', 'video' => 'Video call'];

    public function __construct(private readonly PricingFloorService $pricingFloorService) {}

    /**
     * @return array<string, array<string, mixed>>
     */
    private function configs(): array
    {
        return [
            'types' => [
                'model' => ConsultationType::class,
                'route' => 'consultation-types',
                'title' => 'Consultation types',
                'singular' => 'consultation type',
                'columns' => ['code' => 'Code', 'name' => 'Name', 'default_duration_minutes' => 'Default minutes', 'billing_mode' => 'Billing', 'is_active' => 'Active'],
                'fields' => ['code', 'name', 'description', 'default_duration_minutes', 'billing_mode', 'initial_minutes', 'increment_minutes', 'grace_minutes', 'sort_order', 'is_active'],
            ],
            'prices' => [
                'model' => PriceRule::class,
                'route' => 'pricing',
                'title' => 'Consultation pricing',
                'singular' => 'price rule',
                'columns' => ['scope_type' => 'Scope', 'consultation_type_id' => 'Mode', 'duration_minutes' => 'Minutes', 'amount_minor' => 'Price', 'effective_from' => 'Effective from', 'is_active' => 'Active'],
                'fields' => ['scope_type', 'scope_id', 'consultation_type_id', 'duration_minutes', 'amount_minor', 'currency', 'effective_from', 'effective_to', 'is_active'],
            ],
            'commission' => [
                'model' => CommissionRule::class,
                'route' => 'commission',
                'title' => 'Platform commission',
                'singular' => 'commission rule',
                'columns' => ['scope_type' => 'Scope', 'rate_bps' => 'Rate', 'fixed_minor' => 'Fixed fee', 'cap_minor' => 'Cap', 'effective_from' => 'Effective from', 'is_active' => 'Active'],
                'fields' => ['scope_type', 'scope_id', 'rate_bps', 'fixed_minor', 'cap_minor', 'currency', 'effective_from', 'effective_to', 'is_active'],
            ],
            'taxes' => [
                'model' => TaxRule::class,
                'route' => 'taxes',
                'title' => 'Tax rules',
                'singular' => 'tax rule',
                'columns' => ['scope_type' => 'Scope', 'tax_code' => 'Tax code', 'rate_bps' => 'Rate', 'effective_from' => 'Effective from', 'is_active' => 'Active'],
                'fields' => ['scope_type', 'scope_id', 'tax_code', 'rate_bps', 'effective_from', 'effective_to', 'is_active'],
            ],
            'policies' => [
                'model' => CancellationPolicy::class,
                'route' => 'policies',
                'title' => 'Cancellation policies',
                'singular' => 'cancellation policy',
                'columns' => ['scope_type' => 'Scope', 'hours_before' => 'Hours before', 'refund_rate_bps' => 'Refund', 'fee_minor' => 'Fee', 'is_active' => 'Active'],
                'fields' => ['scope_type', 'scope_id', 'hours_before', 'refund_rate_bps', 'fee_minor', 'currency', 'effective_from', 'effective_to', 'is_active'],
            ],
            'packages' => [
                'model' => ConsultationPackage::class,
                'route' => 'consultation-packages',
                'title' => 'Fixed consultation sessions',
                'singular' => 'fixed session package',
                'columns' => ['consultation_type_id' => 'Mode', 'duration_minutes' => 'Minutes', 'price_minor' => 'Price', 'followup_limit' => 'Follow-ups', 'is_active' => 'Active'],
                'fields' => ['consultation_type_id', 'duration_minutes', 'description', 'price_minor', 'currency', 'followup_limit', 'includes_written_summary', 'cancellation_policy_id', 'sort_order', 'is_active'],
                'booleans' => ['includes_written_summary', 'is_active'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function config(string $resource): array
    {
        $config = $this->configs()[$resource] ?? abort(404);
        $config['resource'] = $resource;

        return $config;
    }

    public function minimum(): View
    {
        return view('admin.pricing.minimum', [
            'amountMinor' => $this->pricingFloorService->minimumMinor(),
        ]);
    }

    public function basePrices(): View
    {
        $packages = ConsultationPackage::query()->with('consultationType')->get()
            ->keyBy(fn (ConsultationPackage $package): string => $package->consultationType->code.'.'.$package->duration_minutes);

        return view('admin.pricing.base', [
            'modes' => self::BASE_MODES,
            'durations' => ConsultationPackage::ALLOWED_DURATIONS,
            'packages' => $packages,
        ]);
    }

    public function updateBasePrices(Request $request, AuditService $audit): RedirectResponse
    {
        $rules = [];
        foreach (self::BASE_MODES as $code => $label) {
            foreach (ConsultationPackage::ALLOWED_DURATIONS as $duration) {
                $rules["prices.$code.$duration"] = ['required', 'numeric', 'decimal:0,2', 'between:0.01,1000000'];
                $rules["instant.$code.$duration"] = ['nullable', 'numeric', 'decimal:0,2', 'between:0.01,1000000'];
            }
        }
        $data = $request->validate($rules);
        $minimum = $this->pricingFloorService->minimumMinor();
        foreach (['prices', 'instant'] as $group) {
            foreach ($data[$group]['chat'] ?? [] as $duration => $amount) {
                if ($amount !== null && (int) round((float) $amount * 100) < $minimum) {
                    throw ValidationException::withMessages(["$group.chat.$duration" => 'The chat price is below the configured chat minimum.']);
                }
            }
        }

        DB::transaction(function () use ($data, $request, $audit): void {
            $typeIds = ConsultationType::query()->whereIn('code', array_keys(self::BASE_MODES))->pluck('id', 'code');
            foreach (array_keys(self::BASE_MODES) as $code) {
                foreach (ConsultationPackage::ALLOWED_DURATIONS as $duration) {
                    $package = ConsultationPackage::query()->firstOrNew([
                        'consultation_type_id' => $typeIds[$code],
                        'duration_minutes' => $duration,
                    ]);
                    $fields = ['price_minor', 'is_active', 'metadata'];
                    $before = $package->only($fields);
                    $metadata = [...($package->metadata ?? []), 'admin_base_price' => true];
                    if (array_key_exists($duration, $data['instant'][$code] ?? [])) {
                        $fee = $data['instant'][$code][$duration];
                        if ($fee === null) {
                            unset($metadata['instant_fee_minor']);
                        } else {
                            $metadata['instant_fee_minor'] = (int) round((float) $fee * 100);
                        }
                    }
                    $package->fill([
                        'price_minor' => (int) round((float) $data['prices'][$code][$duration] * 100),
                        'currency' => 'INR',
                        'is_active' => true,
                        'metadata' => $metadata,
                    ])->save();
                    if ($package->wasChanged() || $package->wasRecentlyCreated) {
                        $audit->record('consultation.base_price_updated', ConsultationPackage::class,
                            $package->id, $before, $package->only($fields), $request->user());
                    }
                }
            }
        });

        return back()->with('success', 'Base session prices saved.');
    }

    public function updateMinimum(UpdatePricingFloorRequest $request): RedirectResponse
    {
        $amountMinor = (int) $request->validated('amount_minor');
        $this->pricingFloorService->update($amountMinor, $request->user());

        return back()->with('success', 'Chat minimum price saved.');
    }

    private function findRecord(string $resource, int|string $record): Model
    {
        $modelClass = $this->config($resource)['model'];

        if ($resource === 'packages' && is_string($record)) {
            return $modelClass::query()->where('public_id', $record)->firstOrFail();
        }

        return $modelClass::query()->findOrFail($record);
    }

    public function index(Request $request, string $resource): View
    {
        $config = $this->config($resource);
        $modelClass = $config['model'];
        $search = $request->string('q')->toString();

        $query = $modelClass::query();

        if (in_array($resource, ['prices', 'packages'], true)) {
            $query->with('consultationType');
        }

        $records = $query
            ->when($search !== '', function ($query) use ($search): void {
                $query->where('scope_type', 'ilike', '%'.$search.'%')
                    ->orWhere('name', 'ilike', '%'.$search.'%')
                    ->orWhere('code', 'ilike', '%'.$search.'%')
                    ->orWhere('tax_code', 'ilike', '%'.$search.'%');
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.pricing.index', [
            'records' => $records,
            'config' => $config,
            'search' => $search,
        ]);
    }

    public function create(string $resource): View
    {
        return view('admin.pricing.form', [
            'config' => $this->config($resource),
            'record' => null,
            'options' => $this->options($resource),
        ]);
    }

    public function store(PricingRequest $request, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $data = $request->validated();

        if ($resource === 'packages') {
            $data['metadata'] = ['description' => $data['description'] ?? null];
            unset($data['description']);
            $data['includes_written_summary'] = $request->boolean('includes_written_summary');
        }

        $config['model']::query()->create($this->normalize($data));

        return redirect()->route('admin.'.$config['route'].'.index')
            ->with('success', ucfirst($config['singular']).' created successfully.');
    }

    public function edit(int|string $record, string $resource): View
    {
        return view('admin.pricing.form', [
            'config' => $this->config($resource),
            'record' => $this->findRecord($resource, $record),
            'options' => $this->options($resource),
        ]);
    }

    public function update(PricingRequest $request, int|string $record, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $model = $this->findRecord($resource, $record);
        $data = $request->validated();

        if ($resource === 'packages') {
            if (array_key_exists('description', $data)) {
                $data['metadata'] = array_merge($model->metadata ?? [], ['description' => $data['description']]);
                unset($data['description']);
            }
            $data['includes_written_summary'] = $request->boolean('includes_written_summary');
        }

        $data = $this->normalize($data);

        if (! array_key_exists('is_active', $data)) {
            unset($data['is_active']);
        }

        $model->update($data);

        return redirect()->route('admin.'.$config['route'].'.index')
            ->with('success', ucfirst($config['singular']).' updated successfully.');
    }

    public function destroy(int|string $record, string $resource): RedirectResponse
    {
        $config = $this->config($resource);
        $this->findRecord($resource, $record)->update(['is_active' => false]);

        return redirect()->route('admin.'.$config['route'].'.index')
            ->with('success', ucfirst($config['singular']).' deactivated.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        foreach (['effective_from', 'effective_to'] as $field) {
            if (filled($data[$field] ?? null)) {
                $data[$field] = CarbonImmutable::parse($data[$field], 'Asia/Kolkata')->utc();
            }
        }

        unset($data['lawyer_share']);
        if (array_key_exists('scope_id', $data) && $data['scope_id'] === '') {
            $data['scope_id'] = null;
        }
        if (array_key_exists('effective_to', $data) && $data['effective_to'] === '') {
            $data['effective_to'] = null;
        }
        foreach (['followup_limit', 'cancellation_policy_id'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }
        foreach (['includes_written_summary', 'is_active'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (bool) $data[$field];
            }
        }
        foreach (['fixed_minor', 'cap_minor', 'increment_minutes', 'grace_minutes', 'sort_order'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                unset($data[$field]);
            }
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function options(string $resource): array
    {
        return [
            'scope' => [
                'global' => [
                    'value' => '',
                    'label' => 'Global — no scope ID required',
                ],
                'category' => ExpertiseCategory::query()->orderBy('name')->pluck('name', 'id'),
                'subcategory' => ExpertiseSubcategory::query()->orderBy('name')->pluck('name', 'id'),
                'lawyer' => LawyerProfile::query()->orderBy('display_name')->pluck('display_name', 'id'),
                'state' => State::query()->orderBy('name')->pluck('name', 'id'),
                'consultation_type' => ConsultationType::query()->orderBy('name')->pluck('name', 'id'),
            ],
            'consultation_type' => ConsultationType::query()->orderBy('name')->pluck('name', 'id'),
            'cancellation_policy' => CancellationPolicy::query()->orderBy('id')->get()
                ->mapWithKeys(fn (CancellationPolicy $policy): array => [$policy->id => 'Policy #'.$policy->id.' ('.$policy->scope_type.')'])
                ->all(),
        ];
    }
}
