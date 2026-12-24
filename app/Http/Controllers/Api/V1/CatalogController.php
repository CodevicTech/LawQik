<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExpertiseCategoryResource;
use App\Http\Resources\ExpertiseSubcategoryResource;
use App\Http\Resources\HomepageBannerResource;
use App\Models\City;
use App\Models\Consultation;
use App\Models\ConsultationPackage;
use App\Models\ConsultationType;
use App\Models\Country;
use App\Models\District;
use App\Models\ExpertiseSubcategory;
use App\Models\HomepageBanner;
use App\Models\Language;
use App\Models\ServiceFee;
use App\Models\State;
use App\Models\StaticPage;
use App\Models\SystemSetting;
use App\Services\CatalogService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function __construct(private readonly CatalogService $catalogService) {}

    public function policy(string $slug): JsonResponse
    {
        $page = StaticPage::query()->where('slug', $slug)->where('is_published', true)
            ->firstOrFail(['title', 'body']);

        return ApiResponse::success($page->only(['title', 'body']));
    }

    public function directory(): JsonResponse
    {
        $states = $this->catalogService->states();
        $districts = District::query()->where('is_active', true)->whereIn('state_id', $states->modelKeys())
            ->orderBy('name')->get(['id', 'name', 'state_id']);

        return ApiResponse::success([
            'categories' => ExpertiseCategoryResource::collection($this->catalogService->categories()),
            'document_types' => $this->catalogService->documentTypes(),
            'document_review_prices' => array_column($this->catalogService->documentReviewPricing(), 'price_minor'),
            'states' => $states->map->only(['id', 'name']),
            'districts' => $districts,
            'cities' => City::query()->where('is_active', true)->whereIn('district_id', $districts->modelKeys())
                ->orderBy('name')->get(['id', 'name', 'district_id', 'state_id']),
            'languages' => Language::query()->where('is_active', true)->orderBy('name')->get(['name', 'code']),
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        $categories = $this->catalogService->categories($request->string('search')->toString() ?: null);

        return ApiResponse::success(ExpertiseCategoryResource::collection($categories));
    }

    public function subcategories(int $category): JsonResponse
    {
        return ApiResponse::success(
            ExpertiseSubcategoryResource::collection($this->catalogService->subcategories($category)),
        );
    }

    public function subcategory(ExpertiseSubcategory $subcategory): JsonResponse
    {
        return ApiResponse::success(new ExpertiseSubcategoryResource($subcategory->load('category')));
    }

    public function countries(): JsonResponse
    {
        return ApiResponse::success($this->catalogService->countries()->map(fn (Country $country) => [
            'id' => $country->id,
            'name' => $country->name,
            'iso_code' => $country->iso_code,
        ])->all());
    }

    public function states(Request $request): JsonResponse
    {
        $countryId = $request->integer('country_id') ?: null;

        return ApiResponse::success($this->catalogService->states($countryId)->map(fn (State $state) => [
            'id' => $state->id,
            'name' => $state->name,
            'code' => $state->code,
            'country_id' => $state->country_id,
        ])->all());
    }

    public function districts(State $state): JsonResponse
    {
        return ApiResponse::success($state->districts()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (District $district) => [
                'id' => $district->id,
                'name' => $district->name,
                'code' => $district->code,
                'state_id' => $district->state_id,
            ])->all());
    }

    public function cities(District $district): JsonResponse
    {
        return ApiResponse::success($district->cities()->where('is_active', true)->orderBy('name')->limit(100)->get()
            ->map(fn ($city) => [
                'id' => $city->id,
                'name' => $city->name,
                'district_id' => $city->district_id,
                'state_id' => $city->state_id,
            ])->all());
    }

    public function languages(): JsonResponse
    {
        return ApiResponse::success(Language::query()->where('is_active', true)->orderBy('name')
            ->get()->map(fn (Language $language) => [
                'code' => $language->code,
                'name' => $language->name,
            ])->all());
    }

    public function consultationTypes(): JsonResponse
    {
        return ApiResponse::success(ConsultationType::query()->where('is_active', true)->orderBy('sort_order')
            ->get()->map(fn (ConsultationType $type) => [
                'id' => $type->id,
                'code' => $type->code,
                'name' => $type->name,
                'description' => $type->description,
                'default_duration_minutes' => $type->default_duration_minutes,
                'billing_mode' => $type->billing_mode,
                'initial_minutes' => $type->initial_minutes,
                'increment_minutes' => $type->increment_minutes,
                'grace_minutes' => $type->grace_minutes,
            ])->all());
    }

    public function consultationPackages(): JsonResponse
    {
        $packages = ConsultationPackage::query()
            ->with('consultationType')
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ConsultationPackage $package) => [
                'public_id' => $package->public_id,
                'type_code' => $package->consultationType?->code,
                'type_name' => $package->consultationType?->name,
                'description' => $package->metadata['description'] ?? $package->consultationType?->description,
                'duration_minutes' => $package->duration_minutes,
                'price_minor' => $package->price_minor,
                'currency' => $package->currency,
                'followup_limit' => $package->followup_limit,
                'includes_written_summary' => $package->includes_written_summary,
            ])
            ->all();

        return ApiResponse::success($packages);
    }

    /**
     * Public feed of active homepage posters, ordered by administrator-controlled
     * sort order. Date windows are evaluated entirely on the server.
     */
    public function appContacts(string $app): JsonResponse
    {
        $contacts = SystemSetting::query()->find('app.'.$app.'.contacts')?->value ?? [];
        $downloadUrl = $app === 'client'
            ? ($contacts['download_url'] ?? config('app.customer_app_url'))
            : null;
        if (! is_string($downloadUrl) || ! filter_var($downloadUrl, FILTER_VALIDATE_URL) || parse_url($downloadUrl, PHP_URL_SCHEME) !== 'https') {
            $downloadUrl = null;
        }

        return ApiResponse::success([
            'service_cards' => $app === 'client' ? (SystemSetting::query()->find('app.client.service_cards')?->value ?? []) : [],
            'custom_services' => $app === 'client' ? ServiceFee::query()->customCatalogue()
                ->with('subcategory')->orderBy('sort_order')->orderBy('id')->get()->map->catalogueEntry() : [],
            'document_types' => $app === 'client' ? $this->catalogService->documentTypes() : [],
            'download_url' => $downloadUrl,
            'email' => $contacts['email'] ?? null,
            'whatsapp' => $contacts['whatsapp'] ?? null,
            'facebook' => $contacts['facebook'] ?? null,
            'instagram' => $contacts['instagram'] ?? null,
            'linkedin' => $contacts['linkedin'] ?? null,
            'youtube' => $contacts['youtube'] ?? null,
            'x' => $contacts['x'] ?? null,
        ]);
    }

    public function instantConsultationActivity(): JsonResponse
    {
        $count = Consultation::query()->where('mode', 'instant')->where('status', 'active')->count();

        return ApiResponse::success(['ongoing' => $count]);
    }

    public function banners(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'placement' => ['sometimes', 'string', 'in:home,lawyer_home,news,app_home,category,checkout'],
        ]);
        $placement = $validated['placement'] ?? 'home';

        $banners = HomepageBanner::query()
            ->where('is_active', true)
            ->where('placement', $placement)
            ->where(fn ($query) => $query
                ->whereNull('starts_at')
                ->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query
                ->whereNull('ends_at')
                ->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->limit(20)
            ->get();

        return ApiResponse::success(HomepageBannerResource::collection($banners));
    }
}
