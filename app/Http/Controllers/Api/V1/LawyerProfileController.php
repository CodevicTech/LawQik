<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateLawyerProfileRequest;
use App\Http\Resources\LawyerProfileResource;
use App\Models\Consultation;
use App\Models\ConsultationOffer;
use App\Models\ConsultationReview;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LawyerProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profileService) {}

    public function show(Request $request): JsonResponse
    {
        return ApiResponse::success(
            new LawyerProfileResource($this->profileService->ownLawyerProfile($request->user())),
        );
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
