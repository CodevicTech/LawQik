<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CommunityController;
use App\Http\Requests\Api\V1\RegisterCustomerRequest;
use App\Http\Requests\Api\V1\RegisterLawyerRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ServiceOrderResource;
use App\Models\ExpertiseSubcategory;
use App\Models\HomepageBanner;
use App\Models\LawyerProfile;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\SystemSetting;
use App\Services\AuthService;
use App\Services\PasswordRecoveryService;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use App\Support\WebsiteCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WebsiteController extends Controller
{
    public function home(ProfileService $profiles): View
    {
        $images = HomepageBanner::query()
            ->whereIn('placement', ['website_hero', 'website_banner'])
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (HomepageBanner $banner) => self::publicAssetUrl($banner->image_url) !== null);

        $latest = $this->publicAnswers()->selectRaw('a.post_id, max(a.id) as answer_id')->groupBy('a.post_id');
        $answered = $this->publicQuestions()
            ->joinSub($latest, 'latest', 'latest.post_id', '=', 'q.id')
            ->join('community_responses as answer', 'answer.id', '=', 'latest.answer_id')
            ->join('lawyer_profiles as advocate', 'advocate.user_id', '=', 'answer.user_id')
            ->addSelect('answer.body as answer', 'answer.created_at as answered_at', 'advocate.display_name as advocate')
            ->orderByDesc('answer.created_at')->orderByDesc('answer.id')->limit(3)->get();

        return view('website-home', [
            'hero' => $images->firstWhere('placement', 'website_hero'),
            'banners' => $images->where('placement', 'website_banner')->take(8),
            'advocates' => $this->homeAdvocates($profiles),
            'answered' => $answered,
            'appUrl' => $this->appDownloadUrl(),
        ]);
    }

    public function advocateCarousel(ProfileService $profiles): Response
    {
        return response()->view('website-partials.advocate-carousel', ['advocates' => $this->homeAdvocates($profiles)])
            ->header('Cache-Control', 'no-store');
    }

    private function homeAdvocates(ProfileService $profiles): Collection
    {
        return $profiles->publicLawyers(['prioritize_online' => true, 'per_page' => 8])->getCollection();
    }

    public static function publicAssetUrl(?string $url): ?string
    {
        if ($url === null || preg_match('/[\x00-\x20\\\\]/', $url)) {
            return null;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return filter_var($url, FILTER_VALIDATE_URL) && in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) ? $url : null;
    }

    public function service(Request $request, string $service): View|RedirectResponse
    {
        $description = WebsiteCatalog::all()[$service] ?? abort(404);
        if (in_array($service, ['voice', 'video'], true)) {
            return redirect()->route('website.app', ['service' => 'consultation', 'mode' => $service]);
        }

        $flow = WebsiteCatalog::flow($service);
        $lawyerId = $request->integer('lawyer');
        $lawyer = $lawyerId > 0
            ? LawyerProfile::query()->where('is_active', true)->where('verification_status', 'approved')->findOrFail($lawyerId)
            : null;
        if ($lawyer && in_array($flow, ['chat', 'session'], true)) {
            abort_unless(in_array('chat', $lawyer->consultation_modes ?? ['chat'], true), 404);
        }

        $topics = collect();
        if ($request->user('customer-web') && in_array($flow, ['chat', 'session', 'advice'], true)) {
            $topics = ExpertiseSubcategory::query()->where('is_active', true)
                ->whereHas('category', fn ($query) => $query->where('is_active', true))
                ->when($lawyer, fn ($query) => $query->whereIn('id', $lawyer->expertise()->where('is_active', true)->select('subcategory_id')))
                ->orderBy('name')->get(['id', 'name']);
        }

        return view('website-service', compact('service', 'flow', 'description', 'lawyer', 'topics'));
    }

    public function questions(Request $request): View
    {
        $query = mb_substr($request->string('q')->trim()->value(), 0, 120);
        $questions = $this->publicQuestions()
            ->when($query !== '', fn (Builder $builder) => $builder->whereAny(['q.title', 'q.body'], 'ilike', '%'.addcslashes($query, '\\%_').'%'))
            ->selectSub($this->publicAnswers()->whereColumn('a.post_id', 'q.id')->selectRaw('count(*)'), 'answer_count')
            ->orderByDesc('q.id')->simplePaginate(12)->appends(['q' => $query]);

        return view('website-questions', compact('questions', 'query'));
    }

    public function question(int $question): View
    {
        $question = $this->publicQuestions()->find($question, ['q.id', 'q.title', 'q.body', 'q.category']);
        abort_if($question === null, 404);
        $answers = $this->publicAnswers()->where('a.post_id', $question->id)
            ->select('a.body', 'p.display_name as advocate')->oldest('a.id')->simplePaginate(20);

        return view('website-questions', compact('question', 'answers'));
    }

    private function publicQuestions(): Builder
    {
        return DB::table('community_posts as q')->where('q.section', 'advice')->whereNull('q.hidden_at')
            ->where(fn ($query) => $query->whereNull('q.demo_key')->orWhere('q.demo_key', 'not like', 'community-preview-%'))
            ->select('q.id', 'q.title', 'q.body', 'q.category');
    }

    private function publicAnswers(): Builder
    {
        return DB::table('community_responses as a')->join('lawyer_profiles as p', 'p.user_id', '=', 'a.user_id')
            ->where('p.verification_status', 'approved')->where('p.is_active', true);
    }

    public function serviceOrders(Request $request): JsonResponse
    {
        $orders = ServiceOrder::query()->where('customer_id', $request->user()->id)->latest('id')->paginate(15);

        return ApiResponse::success(ServiceOrderResource::collection($orders)->response()->getData(true));
    }

    public function payments(Request $request): JsonResponse
    {
        $payments = Payment::query()->where('customer_id', $request->user()->id)
            ->where(fn ($query) => $query->whereNull('consultation_id')
                ->orWhereHas('consultation.consultationType', fn ($type) => $type->where('code', 'chat')))
            ->latest('id')->paginate(15);

        return ApiResponse::success(PaymentResource::collection($payments)->response()->getData(true));
    }

    public function lawyers(Request $request, ProfileService $profiles): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'mode' => ['nullable', Rule::in(['chat', 'voice', 'video'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $lawyers = $profiles->publicLawyers([
                'directory_term' => $filters['q'] ?? null,
                'consultation_mode' => $filters['mode'] ?? null,
                'per_page' => 12,
            ])->appends(array_filter([
                'q' => $filters['q'] ?? null,
                'mode' => $filters['mode'] ?? null,
            ]));
        } catch (QueryException $exception) {
            report($exception);
            $lawyers = null;
        }

        return view('website-lawyers', compact('lawyers', 'filters'));
    }

    public function lawyer(Request $request, int $lawyer): View
    {
        $profile = LawyerProfile::query()
            ->where('verification_status', 'approved')
            ->where('is_active', true)
            ->with(['expertise.subcategory', 'languages', 'practiceState', 'practiceCity'])
            ->withCount('publishedReviews as reviews_count')
            ->findOrFail($lawyer);

        $customer = $request->user('customer-web');
        $saved = $customer !== null && DB::table('saved_lawyers')->where([
            'user_id' => $customer->id,
            'lawyer_profile_id' => $profile->id,
        ])->exists();

        return view('website-lawyer', compact('profile', 'saved'));
    }

    public function resources(Request $request): View
    {
        $section = $request->string('section')->value();
        try {
            $articles = $this->publicArticles()
                ->when(in_array($section, CommunityController::SECTIONS, true), fn ($query) => $query->where('section', $section))
                ->latest('created_at')->simplePaginate(12)->appends(['section' => $section]);
        } catch (QueryException $exception) {
            report($exception);
            $articles = null;
        }

        return view('website-resources', compact('articles', 'section'));
    }

    public function article(int $article): View
    {
        $article = $this->publicArticles()->find($article);
        abort_if($article === null, 404);

        return view('website-resources', compact('article'));
    }

    private function publicArticles(): Builder
    {
        return DB::table('community_posts')
            ->whereIn('section', ['news', 'learning', 'codes', 'judgments'])
            ->whereNull('hidden_at')
            ->where(function ($query): void {
                $query->whereNull('demo_key')->orWhere('demo_key', 'not like', 'community-preview-%');
            })
            ->select('id', 'title', 'body', 'created_at');
    }

    public function ask(Request $request): View
    {
        return view('website-ask', [
            'categories' => CommunityController::ADVICE_CATEGORIES,
            'customer' => $request->user('customer-web'),
            'next' => $request->string('next')->value(),
            'lawyer' => $request->integer('lawyer'),
        ]);
    }

    public function signIn(Request $request, AuthService $auth): RedirectResponse
    {
        $credentials = $request->validate([
            'identity' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string'],
        ]);
        $identity = $credentials['identity'];
        try {
            $user = $auth->authenticate([
                'identifier' => $identity,
                'password' => $credentials['password'],
            ], 'customer');
        } catch (ApiException) {
            throw ValidationException::withMessages(['identity' => 'Unable to sign in. Check your details or try again later.']);
        }

        if (! $user->hasRole('customer')) {
            throw ValidationException::withMessages(['identity' => 'A LawQik customer account is required.']);
        }

        Auth::guard('customer-web')->login($user);
        $request->session()->regenerate();

        $next = $request->string('next')->value();
        if ($next === 'services') {
            return redirect()->route('website.services');
        }
        if (isset(WebsiteCatalog::all()[$next])) {
            return redirect()->route('website.service', ['service' => $next, 'lawyer' => $request->integer('lawyer') ?: null]);
        }

        return redirect()->route('website.ask');
    }

    public function postQuestion(Request $request, CommunityController $community): RedirectResponse
    {
        $customer = $request->user('customer-web');
        if ($customer === null) {
            return redirect()->route('website.ask')->withErrors(['identity' => 'Sign in to post your question.']);
        }

        abort_unless(
            $customer->account_type === 'customer' && $customer->hasRole('customer') && ! in_array($customer->status, ['suspended', 'banned'], true),
            403,
        );

        Auth::shouldUse('customer-web');
        $community->question($request);

        return redirect()->route('website.ask')->with('question_posted', true);
    }

    public function signOut(Request $request): RedirectResponse
    {
        Auth::guard('customer-web')->logout();
        $request->session()->regenerate();

        return redirect()->route('website.ask');
    }

    public function registerLawyer(RegisterLawyerRequest $request, AuthService $auth): RedirectResponse
    {
        $auth->registerLawyer($request->validated(), issueToken: false);

        return redirect()->route('website.lawyer.register')->with('registered', true);
    }

    public function registerCustomer(RegisterCustomerRequest $request, AuthService $auth): RedirectResponse
    {
        $request->validate(['username' => ['required']]);
        $auth->registerCustomer($request->validated(), issueToken: false);

        return redirect()->route('website.customer.login')->with('notice', 'Account created. Sign in to continue.');
    }

    public function passwordRecovery(Request $request): View
    {
        $screen = match (true) {
            $request->session()->has('recovery.token') => 'new-password',
            $request->session()->has('recovery.challenge') => 'verify-codes',
            default => 'recover',
        };

        return view('website-auth', compact('screen'));
    }

    public function submitPasswordRecovery(Request $request, PasswordRecoveryService $recovery): RedirectResponse
    {
        $step = $request->validate(['step' => 'required|in:identify,verify,reset,restart'])['step'];
        $session = $request->session();
        try {
            if ($step === 'restart') {
                $session->forget('recovery');
            } elseif ($step === 'identify') {
                $identity = $request->validate(['identifier' => 'required|string|max:254'])['identifier'];
                $session->forget('recovery');
                $session->put('recovery.challenge', $recovery->begin($identity));
            } elseif ($step === 'verify' && $session->has('recovery.challenge')) {
                $codes = $request->validate(['email_code' => ['required', 'digits:6'], 'sms_code' => ['required', 'digits:6']]);
                $token = $recovery->verify($session->get('recovery.challenge'), $codes['email_code'], $codes['sms_code']);
                $session->put('recovery.token', $token);
            } elseif ($step === 'reset' && $session->has('recovery.token')) {
                $password = $request->validate(['password' => 'required|string|min:8|max:72|confirmed'])['password'];
                $recovery->reset($session->get('recovery.challenge'), $session->get('recovery.token'), $password);
                $session->forget('recovery');

                return redirect()->route('website.customer.login')->with('notice', 'Password updated. Sign in again.');
            }
        } catch (ApiException $exception) {
            return back()->withErrors(['recovery' => $exception->getMessage()]);
        }

        return redirect()->route('website.customer.recovery');
    }

    public function app(Request $request): View|RedirectResponse
    {
        $service = $request->validate([
            'service' => ['nullable', Rule::in(['consultation', 'analysis', 'review', 'account', 'drafting', 'advice', 'session'])],
            'lawyer' => ['nullable', 'string', 'max:180'],
            'mode' => ['nullable', Rule::in(['chat', 'voice', 'video'])],
        ]);

        $selected = $service['service'] ?? null;
        if (in_array($selected, ['analysis', 'review', 'drafting', 'advice', 'session'], true)) {
            return redirect()->route('website.service', $selected);
        }
        if ($selected === 'consultation' && ($service['mode'] ?? null) === 'chat') {
            return redirect()->route('website.service', 'chat');
        }

        return view('website-app', ['service' => $service, 'appUrl' => $this->appDownloadUrl()]);
    }

    private function appDownloadUrl(): ?string
    {
        $appUrl = SystemSetting::query()->find('app.client.contacts')?->value['download_url'] ?? config('app.customer_app_url');
        if (! is_string($appUrl) || ! filter_var($appUrl, FILTER_VALIDATE_URL) || parse_url($appUrl, PHP_URL_SCHEME) !== 'https') {
            $appUrl = null;
        }

        return $appUrl;
    }
}
