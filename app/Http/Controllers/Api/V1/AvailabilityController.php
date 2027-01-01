<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAvailabilityRequest;
use App\Http\Requests\Api\V1\StoreOverrideRequest;
use App\Http\Requests\Api\V1\UpdatePresenceRequest;
use App\Models\LawyerAvailability;
use App\Models\LawyerAvailabilityOverride;
use App\Services\AvailabilityService;
use App\Services\FastDispatch;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AvailabilityController extends Controller
{
    public function __construct(private readonly AvailabilityService $availabilityService) {}

    public function index(Request $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();

        return ApiResponse::success([
            'accepts_instant' => $profile->accepts_instant,
            'instant_modes' => $profile->instantModes(),
            'consultation_modes' => $profile->consultation_modes ?? ['chat', 'voice', 'video'],
            'slots' => LawyerAvailability::query()
                ->where('lawyer_profile_id', $profile->id)
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get()
                ->map(fn (LawyerAvailability $slot): array => [
                    'day_of_week' => $slot->day_of_week,
                    'start_time' => $slot->start_time,
                    'end_time' => $slot->end_time,
                    'timezone' => $slot->timezone,
                    'is_active' => $slot->is_active,
                ])->all(),
        ]);
    }

    public function replace(StoreAvailabilityRequest $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();
        DB::transaction(function () use ($profile, $request) {
            $locked = $profile->newQuery()->lockForUpdate()->findOrFail($profile->id);
            $locked->update($request->safe()->only(['accepts_instant', 'instant_modes']));
            $this->availabilityService->replaceSlots($locked, $request->validated('slots', []));
        });

        return $this->index($request);
    }

    public function storeOverride(StoreOverrideRequest $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();
        $override = $this->availabilityService->addOverride($profile, $request->validated());

        return ApiResponse::success([
            'id' => $override->id,
            'date' => $override->date,
            'start_time' => $override->start_time,
            'end_time' => $override->end_time,
            'is_blocked' => $override->is_blocked,
            'reason' => $override->reason,
        ], 'Availability override added.', [], 201);
    }

    public function destroyOverride(Request $request, LawyerAvailabilityOverride $override): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();

        if ($override->lawyer_profile_id !== $profile->id) {
            abort(404);
        }

        $override->delete();

        return ApiResponse::success(null, 'Availability override removed.');
    }

    public function updatePresence(UpdatePresenceRequest $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();
        $presence = $this->availabilityService->updatePresence($profile, $request->validated());
        app(FastDispatch::class)->mirrorPresence($profile, $presence);

        return ApiResponse::success([
            'status' => $presence->status,
            'current_load' => $presence->current_load,
            'max_concurrent' => $presence->max_concurrent,
            'auto_assign_enabled' => $presence->auto_assign_enabled,
            'last_seen_at' => $presence->last_seen_at,
        ], 'Presence updated.');
    }

    public function presence(Request $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()->firstOrFail();
        $presence = $profile->presence;

        return ApiResponse::success($presence === null ? [
            'status' => 'offline',
            'current_load' => 0,
            'max_concurrent' => (int) config('consultation.max_concurrent_consultations', 3),
            'auto_assign_enabled' => true,
        ] : [
            'status' => AvailabilityService::isFresh($presence) ? $presence->status : 'offline',
            'current_load' => $presence->current_load,
            'max_concurrent' => $presence->max_concurrent,
            'auto_assign_enabled' => $presence->auto_assign_enabled,
            'last_seen_at' => $presence->last_seen_at,
        ]);
    }
}
