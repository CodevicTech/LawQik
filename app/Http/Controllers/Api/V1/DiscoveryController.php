<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\LawyerProfileResource;
use App\Models\ConsultationReview;
use App\Models\LawyerProfile;
use App\Services\AvailabilityService;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use App\Support\PracticeCourts;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DiscoveryController extends Controller
{
    public function __construct(
        private readonly ProfileService $profileService,
        private readonly AvailabilityService $availabilityService,
    ) {}

    public function search(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'state_id' => ['sometimes', 'nullable', 'integer', 'exists:states,id'],
            'district_id' => ['sometimes', 'nullable', 'integer', 'exists:districts,id'],
            'high_court' => ['sometimes', 'in:'.implode(',', PracticeCourts::HIGH_COURTS)],
            'court' => ['sometimes', 'in:supreme,high,district'],
            'city_id' => ['sometimes', 'nullable', 'integer', 'exists:cities,id'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:expertise_categories,id'],
            'subcategory_id' => ['sometimes', 'nullable', 'integer', 'exists:expertise_subcategories,id'],
            'min_experience_years' => ['sometimes', 'integer', 'between:0,60'],
            'max_experience_years' => ['sometimes', 'integer', 'between:0,60'],
            'min_rating' => ['sometimes', 'numeric', 'between:0,5'],
            'language_code' => ['sometimes', 'string', 'size:2', 'exists:languages,code'],
            'online_only' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'in:rating,experience'],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $filters['online_only'] = $request->boolean('online_only');

        $profiles = $this->profileService->publicLawyers($filters);
        $viewer = $request->user('sanctum');
        if ($viewer && $profiles->isNotEmpty()) {
            $saved = DB::table('saved_lawyers')->where('user_id', $viewer->id)
                ->whereIn('lawyer_profile_id', $profiles->getCollection()->modelKeys())
                ->pluck('lawyer_profile_id')->flip();
            foreach ($profiles as $profile) {
                $profile->setAttribute('is_saved', $saved->has($profile->id));
            }
        }

        return ApiResponse::success(
            LawyerProfileResource::collection($profiles)
                ->response()->getData(true),
        );
    }

    public function saved(Request $request): JsonResponse
    {
        $profiles = LawyerProfile::query()
            ->whereIn('id', DB::table('saved_lawyers')->select('lawyer_profile_id')->where('user_id', $request->user()->id))
            ->where('verification_status', 'approved')->where('is_active', true)
            ->whereHas('user', fn ($user) => $user->where('status', 'active')->where(fn ($q) => $q->whereNull('email')->orWhere('email', 'not like', '%@lawqik-demo.example')))
            ->with(['user.avatar', 'expertise.subcategory', 'languages', 'practiceState', 'practiceCity.district', 'courtDistrict.state', 'presence'])
            ->withCount(['publishedReviews as reviews_count'])->orderBy('display_name')->get();

        foreach ($profiles as $profile) {
            $profile->setAttribute('is_saved', true);
        }

        return ApiResponse::success(LawyerProfileResource::collection($profiles));
    }

    public function save(Request $request, string $lawyer): JsonResponse
    {
        $request->validate(['saved' => ['required', 'boolean']]);
        $key = ['user_id' => $request->user()->id, 'lawyer_profile_id' => (int) $lawyer];
        if ($request->boolean('saved')) {
            $this->visibleLawyer($lawyer);
            DB::table('saved_lawyers')->insertOrIgnore($key);
        } else {
            DB::table('saved_lawyers')->where($key)->delete();
        }

        return ApiResponse::success(['saved' => $request->boolean('saved')]);
    }

    public function show(Request $request, string $lawyer): JsonResponse
    {
        $profile = $this->visibleLawyer($lawyer);
        $viewer = $request->user('sanctum');
        $profile->setAttribute('is_saved', $viewer && DB::table('saved_lawyers')
            ->where('user_id', $viewer->id)->where('lawyer_profile_id', $profile->id)->exists());

        $profile->loadMissing(['user.avatar', 'expertise.subcategory', 'languages', 'practiceState', 'practiceCity.district', 'courtDistrict.state', 'presence'])
            ->loadCount(['publishedReviews as reviews_count']);

        $delays = $profile->consultations()->where('mode', 'instant')->whereNotNull('accepted_at')
            ->latest('accepted_at')->limit(30)->get(['created_at', 'accepted_at'])
            ->map(fn ($row) => $row->accepted_at->timestamp - $row->created_at->timestamp)
            ->filter(fn ($seconds) => $seconds >= 0);
        $profile->setAttribute('median_accept_seconds', $delays->median());

        return ApiResponse::success(new LawyerProfileResource($profile));
    }

    private function visibleLawyer(string $lawyer): LawyerProfile
    {
        if (! ctype_digit($lawyer)) {
            throw ApiException::notFound('Lawyer profile not found.');
        }

        $profile = LawyerProfile::query()
            ->whereHas('user', fn ($user) => $user->where('status', 'active')->where(fn ($q) => $q->whereNull('email')->orWhere('email', 'not like', '%@lawqik-demo.example')))
            ->find((int) $lawyer);
        if ($profile === null || $profile->verification_status !== 'approved' || ! $profile->is_active) {
            throw ApiException::notFound('Lawyer profile not found.');
        }

        return $profile;
    }

    public function availability(LawyerProfile $lawyer, Request $request): JsonResponse
    {
        $data = $request->validate([
            'timezone' => ['sometimes', 'in:Asia/Kolkata'],
            'date' => ['required', 'date', 'date_format:Y-m-d'],
            'duration_minutes' => ['sometimes', 'integer', 'in:15,30,45'],
        ]);

        $date = $data['date'];
        $duration = (int) ($data['duration_minutes'] ?? 30);
        $slots = $this->availabilityService->availableSlots($lawyer, $date, $duration);

        if (isset($data['timezone'])) {
            $day = CarbonImmutable::parse($date, 'Asia/Kolkata');
            // Existing weekly hours can belong to other time zones.
            foreach ([$day->subDay(), $day->addDay()] as $neighbor) {
                $slots = array_merge($slots, $this->availabilityService->availableSlots($lawyer, $neighbor->toDateString(), $duration));
            }
            $slots = array_values(array_filter($slots, fn (array $slot): bool => CarbonImmutable::parse($slot['start'])->setTimezone('Asia/Kolkata')->toDateString() === $date));
            usort($slots, fn (array $left, array $right): int => CarbonImmutable::parse($left['start']) <=> CarbonImmutable::parse($right['start']));
        }

        return ApiResponse::success([
            'lawyer_profile_id' => $lawyer->id,
            'date' => $date,
            'slots' => $slots,
        ]);
    }

    public function reviews(LawyerProfile $lawyer): JsonResponse
    {
        $reviews = ConsultationReview::query()
            ->with('customer')
            ->where('lawyer_profile_id', $lawyer->id)
            ->where('status', 'published')
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success($reviews->through(fn (ConsultationReview $review): array => [
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'customer' => $review->customer === null ? null : [
                'public_id' => $review->customer->public_id,
                'name' => $review->customer->name,
            ],
            'created_at' => $review->created_at,
        ])->toArray());
    }

    public function block(LawyerProfile $lawyer, Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->id === $lawyer->user_id) {
            throw ApiException::badRequest('You cannot block yourself.', 'SELF_BLOCK_FORBIDDEN');
        }

        DB::table('user_blocks')->updateOrInsert(
            ['blocker_id' => $user->id, 'blocked_id' => $lawyer->user_id],
            ['reason' => $request->string('reason')->toString() ?: null, 'created_at' => now()],
        );

        return ApiResponse::success(null, 'Lawyer blocked.');
    }

    public function unblock(LawyerProfile $lawyer, Request $request): JsonResponse
    {
        DB::table('user_blocks')
            ->where('blocker_id', $request->user()->id)
            ->where('blocked_id', $lawyer->user_id)
            ->delete();

        return ApiResponse::success(null, 'Lawyer unblocked.');
    }
}
