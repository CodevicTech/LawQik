<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateLawyerProfileRequest;
use App\Http\Resources\LawyerProfileResource;
use App\Models\Consultation;
use App\Models\ConsultationOffer;
use App\Models\ConsultationReview;
use App\Models\LawyerProfile;
use App\Models\LawyerServiceRequest;
use App\Models\ServiceFee;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\LawyerServiceApproval;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LawyerProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profileService) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new LawyerProfileResource($this->profileService->ownLawyerProfile($request->user())),
        );
    }

    public function offeredServices(Request $request): JsonResponse
    {
        $profile = $this->profileService->ownLawyerProfile($request->user());
        $services = ServiceFee::query()->customCatalogue()->with('subcategory')->orderBy('sort_order')->orderBy('id')->get();
        $approved = $this->approvedServices($profile);
        $expertise = $profile->expertise()->where('is_active', true)->pluck('subcategory_id')->all();

        return ApiResponse::success([
            'enable_requests' => LawyerServiceRequest::query()->where('lawyer_profile_id', $profile->id)
                ->get(['service_key', 'status', 'reason']),
            'services' => $services->map(fn (ServiceFee $fee) => [
                ...$fee->catalogueEntry(),
                'eligible' => ! in_array($fee->public_id, $profile->blocked_services ?? [], true) && in_array($fee->subcategory_id, $expertise) && (in_array($fee->public_id, $approved, true) || in_array($fee->id, $profile->offered_service_ids ?? [], true)),
                'offered' => in_array($fee->id, $profile->offered_service_ids ?? [], true),
            ]),
            'standard_services' => $this->standardServices($profile),
        ]);
    }

    public function requestService(Request $request, LawyerServiceApproval $approval): JsonResponse
    {
        $data = $request->validate(['service_key' => ['required', 'string', 'max:120']]);
        $profile = $this->profileService->ownLawyerProfile($request->user());
        $service = $approval->resolve($data['service_key']);
        if (! $service) {
            throw ApiException::validation('This service is no longer available.');
        }

        DB::transaction(function () use ($profile, $data, $service): void {
            $profile = LawyerProfile::query()->lockForUpdate()->findOrFail($profile->id);
            if (! in_array($data['service_key'], $profile->blocked_services ?? [], true) && in_array($data['service_key'], $this->approvedServices($profile), true) && $profile->expertise()->where('subcategory_id', $service['area'])->where('is_active', true)->exists()) {
                throw ApiException::validation('You can enable this service in your preferences.');
            }
            $row = LawyerServiceRequest::query()->updateOrCreate(
                ['lawyer_profile_id' => $profile->id, 'service_key' => $data['service_key']],
                ['status' => 'pending', 'reason' => null, 'reviewed_by' => null],
            );
            if ($row->wasRecentlyCreated || $row->wasChanged('status')) {
                app(AuditService::class)->record('lawyer.service_requested',
                    LawyerServiceRequest::class, $row->id, null,
                    ['service_key' => $row->service_key, 'service_title' => $service['title'], 'status' => 'pending'], $profile->user);
            }
        });

        return ApiResponse::success([], 'Service request sent.');
    }

    private function approvedServices(LawyerProfile $profile): array
    {
        return LawyerServiceRequest::where('lawyer_profile_id', $profile->id)
            ->where('status', 'approved')->pluck('service_key')->all();
    }

    private function standardServices(LawyerProfile $profile): array
    {
        $options = [];
        $modes = $profile->consultation_modes ?? ['chat', 'voice', 'video'];
        foreach (['chat' => 'Chat consultation', 'voice' => 'Audio consultation', 'video' => 'Video consultation'] as $id => $title) {
            $options[] = ['public_id' => $id, 'title' => $title, 'expertise' => 'Consultation mode', 'eligible' => true, 'offered' => in_array($id, $modes, true)];
        }
        foreach (['free_chat' => 'Free chat', 'free_questions' => 'Free community questions', 'written_advice' => 'Written advice'] as $id => $title) {
            $options[] = ['public_id' => $id, 'title' => $title, 'expertise' => 'Client requests', 'eligible' => true, 'offered' => $profile->offers($id)];
        }
        $approved = $this->approvedServices($profile);
        $areas = $profile->expertise->where('is_active', true)->pluck('subcategory_id')->all();
        foreach (app(CatalogService::class)->documentTypes() as $type) {
            $id = CatalogService::documentPreference($type['name'], (int) $type['subcategory_id']);
            $options[] = ['public_id' => $id, 'title' => $type['name'], 'expertise' => 'Document review',
                'eligible' => in_array((int) $type['subcategory_id'], $areas) && ($profile->offers($id) || in_array($id, $approved, true)), 'offered' => $profile->offers($id)];
        }

        foreach ($options as &$option) {
            if (in_array($option['public_id'], $profile->blocked_services ?? [], true)) {
                $option['eligible'] = false;
            }
        }

        return $options;
    }

    public function saveOfferedServices(Request $request): JsonResponse
    {
        $profile = $this->profileService->ownLawyerProfile($request->user());
        $data = $request->validate([
            'services' => ['present', 'array'], 'services.*' => ['required', 'ulid', 'distinct'],
            'standard_services' => ['sometimes', 'array'], 'standard_services.*' => ['required', 'string', 'distinct'],
        ]);

        return DB::transaction(function () use ($profile, $data) {
            $profile = LawyerProfile::lockForUpdate()->findOrFail($profile->id);
            if (array_intersect($profile->blocked_services ?? [], [...$data['services'], ...($data['standard_services'] ?? [])])) {
                throw ApiException::validation('An administrator disabled this service. Refresh your service settings.');
            }
            $approved = $this->approvedServices($profile);
            $ids = ServiceFee::query()->customCatalogue()
                ->where(fn ($query) => $query->whereIn('public_id', $approved)
                    ->orWhereIn('id', array_filter($profile->offered_service_ids ?? [], 'is_int')))->whereIn('public_id', $data['services'])
                ->whereIn('subcategory_id', $profile->expertise()->where('is_active', true)->select('subcategory_id'))
                ->pluck('id')->all();
            if (count($ids) !== count($data['services'])) {
                throw ApiException::validation('Choose active services that match your profile expertise.');
            }
            $preferences = array_values(array_filter($profile->offered_service_ids ?? [], 'is_string'));
            $attributes = [];
            if (isset($data['standard_services'])) {
                $options = array_column(array_filter($this->standardServices($profile), fn ($option) => $option['eligible']), 'public_id');
                if (array_diff($data['standard_services'], $options) !== []) {
                    throw ApiException::validation('One of the selected services is no longer available.');
                }
                $modes = ['chat', 'voice', 'video'];
                $attributes['consultation_modes'] = array_values(array_intersect($modes, $data['standard_services']));
                $preferences = array_map(fn ($id) => 'disabled:'.$id, array_diff(
                    array_column($this->standardServices($profile), 'public_id'), $modes, $data['standard_services']
                ));
            }
            $profile->update([...$attributes, 'offered_service_ids' => [...$ids, ...$preferences]]);

            return ApiResponse::success([]);
        });
    }

    public function update(UpdateLawyerProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->updateLawyer($request->user(), $request->validated());

        return ApiResponse::success(new LawyerProfileResource($profile), 'Lawyer profile updated.');
    }

    public function updateExpertise(UpdateLawyerProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->updateLawyer($request->user(), [
            'expertise' => $request->validated('expertise', []),
        ]);

        return ApiResponse::success(new LawyerProfileResource($profile), 'Expertise updated.');
    }

    public function updateLanguages(UpdateLawyerProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->updateLawyer($request->user(), [
            'languages' => $request->validated('languages', []),
        ]);

        return ApiResponse::success(new LawyerProfileResource($profile), 'Languages updated.');
    }

    public function updateServiceAreas(UpdateLawyerProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->updateLawyer($request->user(), [
            'service_areas' => $request->validated('service_areas', []),
        ]);

        return ApiResponse::success(new LawyerProfileResource($profile), 'Service areas updated.');
    }

    public function dashboard(Request $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();

        $reviews = ConsultationReview::query()
            ->where('lawyer_profile_id', $profile->id)
            ->where('status', 'published');

        $offers = ConsultationOffer::query()
            ->where('lawyer_profile_id', $profile->id)
            ->where('status', 'offered')
            ->where('expires_at', '>', now())
            ->count();

        return ApiResponse::success([
            'profile_id' => $profile->id,
            'average_rating' => (float) (clone $reviews)->avg('rating'),
            'published_reviews' => (clone $reviews)->count(),
            'active_consultations' => Consultation::query()
                ->where('lawyer_profile_id', $profile->id)
                ->whereIn('status', ['accepted', 'active'])
                ->count(),
            'completed_consultations' => (int) $profile->total_consultations,
            'pending_offers' => $offers,
        ]);
    }
}
