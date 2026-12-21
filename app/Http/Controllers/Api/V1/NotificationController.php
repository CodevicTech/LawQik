<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\NotificationPreferenceRequest;
use App\Http\Resources\NotificationResource;
use App\Models\Notification;
use App\Services\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notificationService) {}

    public function index(Request $request): JsonResponse
    {
        $notifications = Notification::query()
            ->where('user_id', $request->user()->id)
            ->where(fn ($query) => $query->whereNull('data->mirrored_delivery')->orWhereJsonDoesntContain('data->mirrored_delivery', true))
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(NotificationResource::collection($notifications)->response()->getData(true));
    }

    public function markRead(Request $request, Notification $notification): JsonResponse
    {
        $notification = $this->notificationService->markRead($request->user(), $notification);

        return ApiResponse::success(new NotificationResource($notification), 'Notification marked as read.');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $count = $this->notificationService->markAllRead($request->user());

        return ApiResponse::success(['updated' => $count], 'Notifications marked as read.');
    }

    public function preferences(Request $request): JsonResponse
    {
        $preferences = DB::table('notification_preferences')
            ->where('user_id', $request->user()->id)
            ->orderBy('event_type')
            ->orderBy('channel')
            ->get(['event_type', 'channel', 'is_enabled']);

        return ApiResponse::success($preferences->all());
    }

    public function updatePreferences(NotificationPreferenceRequest $request): JsonResponse
    {
        $this->notificationService->replacePreferences($request->user(), $request->validated('preferences', []));

        return $this->preferences($request);
    }
}
