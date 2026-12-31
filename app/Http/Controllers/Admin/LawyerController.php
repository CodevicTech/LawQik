<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewVerificationRequest;
use App\Http\Requests\Admin\UpdateLawyerRequest;
use App\Models\AuditLog;
use App\Models\City;
use App\Models\ConsultationOffer;
use App\Models\ConsultationReview;
use App\Models\DocumentAnalysisOrder;
use App\Models\DraftingOrder;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\LawyerServiceRequest;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PayoutAccount;
use App\Models\ServiceFee;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Models\WrittenAdviceOrder;
use App\Services\AdminService;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\LawyerPhoto;
use App\Services\LawyerPriceApprovalService;
use App\Services\LawyerServiceApproval;
use App\Services\NotificationService;
use App\Services\PayoutService;
use App\Support\PracticeCourts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class LawyerController extends Controller
{
    public function __construct(
        private readonly AdminService $adminService,
        private readonly AuditService $auditService,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $lawyers = LawyerProfile::query()
            ->with(['user', 'practiceState', 'practiceCity', 'wallet'])
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('display_name', 'ilike', '%'.$search.'%')
                    ->orWhere('bar_registration_number', 'ilike', '%'.$search.'%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery
                        ->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('email', 'ilike', '%'.$search.'%'));
            }))
            ->when($status !== '', fn ($query) => $query->where('verification_status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.lawyers.index', [
            'lawyers' => $lawyers,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function show(LawyerProfile $lawyer, CatalogService $catalog, LawyerServiceApproval $approval): View
    {
        $lawyer->load([
            'user.avatar',
            'practiceState',
            'practiceCity',
            'expertise.subcategory',
            'languages.language',
            'verificationDocuments.attachment',
            'wallet',
            'presence',
            'courtDistrict',
        ])->loadCount(['consultations', 'publishedReviews']);

        $profileId = $lawyer->id;
        $expertise = $lawyer->expertise->where('is_active', true)->pluck('subcategory_id')->all();
        $services = [];
        foreach (['chat', 'voice', 'video'] as $mode) {
            $services[] = [ucfirst($mode).' consultation', in_array($mode, $lawyer->consultation_modes ?? ['chat', 'voice', 'video'], true), true, $mode];
        }
        foreach (['free_chat' => 'Free chat', 'free_questions' => 'Free community questions', 'written_advice' => 'Written advice'] as $key => $title) {
            $services[] = [$title, $lawyer->offers($key), true, $key];
        }
        foreach ($catalog->documentTypes() as $type) {
            $area = (int) $type['subcategory_id'];
            $services[] = [$type['name'].' (document review)', $lawyer->offers(CatalogService::documentPreference($type['name'], $area)), in_array($area, $expertise), CatalogService::documentPreference($type['name'], $area)];
        }
        foreach (ServiceFee::query()->customCatalogue()->orderBy('sort_order')->orderBy('id')->get() as $fee) {
            $services[] = [$fee->title, in_array($fee->id, $lawyer->offered_service_ids ?? [], true), in_array($fee->subcategory_id, $expertise), $fee->public_id];
        }

        $serviceRequests = LawyerServiceRequest::query()->where('lawyer_profile_id', $profileId);
        $serviceHistory = AuditLog::query()->where('subject_type', LawyerServiceRequest::class)
            ->whereIn('subject_id', (clone $serviceRequests)->select('id'))->latest('id')
            ->paginate(10, pageName: 'service_history')->withQueryString()->fragment('services');
        $serviceRequests = $serviceRequests->latest('updated_at')->orderByDesc('id')
            ->paginate(10, pageName: 'requests')->withQueryString()->fragment('services');
        $requestNames = $serviceRequests->getCollection()->pluck('service_key')->unique()
            ->mapWithKeys(fn ($key) => [$key => $approval->resolve($key)['title'] ?? $key]);

        $consultations = $lawyer->consultations();
        $serviceOrders = [
            'Written advice' => WrittenAdviceOrder::query()->where('lawyer_profile_id', $profileId),
            'Document analysis' => DocumentAnalysisOrder::query()->where('assigned_lawyer_id', $lawyer->user_id),
            'Drafting' => DraftingOrder::query()->where('assigned_lawyer_id', $lawyer->user_id),
        ];
        $orders = (clone $consultations)->getQuery()->select(['id', 'public_id', 'status', 'created_at'])
            ->selectRaw("'consultations' as kind");
        foreach ($serviceOrders as $label => $query) {
            $orders->unionAll((clone $query)->select(['id', 'public_id', 'status', 'created_at'])
                ->selectRaw('? as kind', [$label]));
        }
        $orderQuery = DB::query()->fromSub($orders->toBase(), 'lawyer_orders');
        $orderCounts = (clone $orderQuery)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $orderStatus = request()->string('order_status')->toString();
        $orderRows = $orderQuery->when($orderStatus !== '', fn ($query) => $query->where('status', $orderStatus))
            ->latest('created_at')->orderBy('kind')->orderByDesc('id')->paginate(10, pageName: 'orders')
            ->withQueryString()->fragment('orders');
        $offers = ConsultationOffer::query()->where('lawyer_profile_id', $profileId)->with('consultation')
            ->latest('id')->paginate(10, pageName: 'offers')->withQueryString()->fragment('orders');

        $payments = Payment::query()->where(function ($query) use ($consultations, $serviceOrders) {
            $query->whereIn('consultation_id', (clone $consultations)->select('id'));
            foreach ($serviceOrders as $serviceOrder) {
                $query->orWhereIn('service_order_id', (clone $serviceOrder)->select('service_order_id')->whereNotNull('service_order_id'));
            }
        })->latest('id')->paginate(10, pageName: 'payments')->withQueryString()->fragment('finances');
        $walletHistory = LedgerEntry::query()->whereHas('account', fn ($query) => $query->where('code', 'lawyer_wallet:'.$profileId))
            ->latest('id')->paginate(10, pageName: 'wallet')->withQueryString()->fragment('finances');
        $withdrawalQuery = WithdrawalRequest::query()->where('lawyer_profile_id', $profileId);
        $pendingWithdrawals = (clone $withdrawalQuery)->whereIn('status', ['requested', 'reviewing', 'approved', 'processing'])->count();
        $withdrawals = $withdrawalQuery->latest('id')->paginate(10, pageName: 'withdrawals')->withQueryString()->fragment('finances');
        $reviews = ConsultationReview::query()->where('lawyer_profile_id', $profileId)->with(['customer', 'consultation'])
            ->latest('id')->paginate(10, pageName: 'reviews')->withQueryString()->fragment('reviews');

        $accounts = auth()->user()->hasRole('admin') ? PayoutAccount::withTrashed()->where('lawyer_profile_id', $profileId)->latest('id')->get() : collect();
        $prices = app(LawyerPriceApprovalService::class)->pricingOverview($lawyer->user)['approved_prices'];

        return view('admin.lawyers.show', compact('accounts', 'prices',
            'lawyer', 'services', 'serviceRequests', 'serviceHistory', 'requestNames', 'orderRows', 'orderCounts',
            'orderStatus', 'offers', 'payments', 'walletHistory', 'pendingWithdrawals', 'withdrawals', 'reviews',
        ));

    }

    public function service(Request $request, LawyerProfile $lawyer, LawyerServiceApproval $approval): RedirectResponse
    {
        $data = $request->validate(['key' => 'required|string|max:150', 'enabled' => 'required|boolean']);
        DB::transaction(function () use ($request, $data, $lawyer, $approval) {
            $profile = LawyerProfile::lockForUpdate()->findOrFail($lawyer->id);
            $key = $data['key'];
            $enabled = (bool) $data['enabled'];
            $modes = ['chat', 'voice', 'video'];
            $blocked = array_diff($profile->blocked_services ?? [], [$key]);
            if (! $enabled) {
                $blocked[] = $key;
            }
            $profile->blocked_services = array_values($blocked);
            if (in_array($key, $modes, true)) {
                $active = array_diff($profile->consultation_modes ?? $modes, [$key]);
                if ($enabled) {
                    $active[] = $key;
                }
                $profile->consultation_modes = array_values($active);
            } else {
                $definition = $approval->resolve($key);
                abort_unless($definition || in_array($key, ['free_chat', 'free_questions', 'written_advice'], true), 422);
                $id = $definition['fee'] ?? null;
                $items = array_filter($profile->offered_service_ids ?? [], fn ($x) => $x !== $id && $x !== 'disabled:'.$key);
                if ($enabled && $definition) {
                    $profile->expertise()->updateOrCreate(['subcategory_id' => $definition['area']], ['is_active' => true]);
                    if ($id) {
                        $items[] = $id;
                    }
                } elseif (! $enabled && ! $id) {
                    $items[] = 'disabled:'.$key;
                }
                $profile->offered_service_ids = array_values($items);
            }
            $profile->save();
            $this->auditService->record('lawyer.service_setting', LawyerProfile::class, $profile->id, [], ['service' => $key, 'enabled' => $enabled], $request->user());
        });

        return back()->with('success', 'Service setting saved.');
    }

    public function payoutQueue(): View
    {
        return view('admin.lawyers.payouts', ['accounts' => PayoutAccount::with('lawyerProfile')->where('is_verified', false)->oldest('id')->paginate(30)]);
    }

    public function payout(Request $request, LawyerProfile $lawyer, PayoutAccount $account, PayoutService $service): RedirectResponse
    {
        abort_unless($account->lawyer_profile_id === $lawyer->id, 404);
        $data = $request->validate(['decision' => 'required|in:approve,reject', 'reason' => 'required_if:decision,reject|nullable|string|max:500']);
        $service->reviewAccount($request->user(), $account, $data['decision'] === 'approve', $data['reason'] ?? null);

        return back()->with('success', 'Payout decision recorded.');
    }

    public function reveal(Request $request, LawyerProfile $lawyer, int $id)
    {
        $row = PayoutAccount::withTrashed()->where('lawyer_profile_id', $lawyer->id)->findOrFail($id);
        $this->auditService->record('payout_account.viewed', get_class($row), $row->id, [], ['lawyer_profile_id' => $lawyer->id], $request->user());
        $value = $row->type === 'upi' ? $row->upi_id_enc : $row->account_number_enc;

        return response()->view('admin.lawyers.reveal', ['row' => $row, 'value' => $value ? Crypt::decryptString($value) : 'Unavailable'])->header('Cache-Control', 'private, no-store');
    }

    public function create(): View
    {
        return view('admin.lawyers.create', [
            'expertise' => ExpertiseSubcategory::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'accepts_instant' => ['sometimes', 'boolean'],
            'expertise_present' => ['sometimes', 'boolean'],
            'expertise_ids' => ['sometimes', 'array'],
            'expertise_ids.*' => ['integer', 'distinct', Rule::exists('expertise_subcategories', 'id')->where('is_active', true)],
            ...PracticeCourts::rules($request),
            'photo' => LawyerPhoto::RULES,
            'display_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'string', 'min:12', 'max:72'],
            'bar_registration_number' => ['nullable', 'string', 'max:100'],
            'experience_years' => ['nullable', 'integer', 'between:0,60'],
            'subcategory_id' => ['nullable', Rule::exists('expertise_subcategories', 'id')->where('is_active', true)],
            'bio' => ['nullable', 'string', 'max:5000'],
        ]);

        $lawyer = DB::transaction(fn (): LawyerProfile => $this->adminService->createLawyer($data, $request->user()));

        return redirect()->route('admin.lawyers.show', $lawyer)->with('success', 'Lawyer added. Review verification to publish the profile.');
    }

    public function demo(Request $request): RedirectResponse
    {
        $created = $this->adminService->addDemoLawyers($request->user());

        return back()->with('success', "$created demo lawyer profiles added. Demo profiles start disabled.");
    }

    public function accountStatus(Request $request, LawyerProfile $lawyer): RedirectResponse
    {
        $active = $request->validate(['active' => ['required', 'boolean']]);
        $enable = (bool) $active['active'];
        $this->changeAccountStatus($lawyer, $request->user(), $enable);

        return back()->with('success', $enable ? 'Lawyer account enabled.' : 'Lawyer account disabled.');
    }

    public function destroy(Request $request, LawyerProfile $lawyer): RedirectResponse
    {
        $this->changeAccountStatus($lawyer, $request->user(), false, delete: true);

        return redirect()->route('admin.lawyers.index')->with('success', 'Lawyer removed. Consultation and payment records were retained.');
    }

    private function changeAccountStatus(LawyerProfile $lawyer, User $actor, bool $enable, bool $delete = false): void
    {
        DB::transaction(function () use ($lawyer, $actor, $enable, $delete): void {
            $lawyer = LawyerProfile::query()->lockForUpdate()->findOrFail($lawyer->id);
            $user = $lawyer->user;
            $before = ['status' => $user->status, 'is_active' => $lawyer->is_active];
            $status = $enable ? 'active' : 'suspended';
            $user->update(['status' => $status]);
            $lawyer->update(['is_active' => $enable && $lawyer->verification_status === 'approved']);

            if (! $before['is_active'] && $lawyer->is_active) {
                app(NotificationService::class)->notify($user, 'verification.activated', 'Your LawQik profile is active', 'Sign in to manage your services and accept consultations.', ['lawyer_profile_id' => $lawyer->id]);
            }
            if (! $enable) {
                $user->tokens()->delete();
                $lawyer->presence()->update(['status' => 'offline']);
            }
            if ($delete) {
                $lawyer->delete();
            }

            $this->auditService->record($delete ? 'lawyer.deleted' : 'lawyer.account_status', LawyerProfile::class,
                $lawyer->id, $before, ['status' => $status, 'is_active' => $lawyer->is_active], $actor);
        });
    }

    public function edit(LawyerProfile $lawyer): View
    {
        return view('admin.lawyers.edit', [
            'lawyer' => $lawyer,
            'expertise' => ExpertiseSubcategory::query()->where('is_active', true)->orderBy('name')->get(),
            'cities' => City::query()->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function update(UpdateLawyerRequest $request, LawyerProfile $lawyer): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($lawyer, $data, $request): void {
            app(LawyerPhoto::class)->replace($lawyer->user, $request->file('photo'));
            $this->adminService->saveExpertise($lawyer, $data);
            unset($data['photo'],$data['expertise_ids'],$data['expertise_present']);
            $before = $lawyer->only(array_keys($data));

            $attributes = array_intersect_key($data, array_flip(['display_name', 'bar_registration_number', 'bar_council', 'enrollment_year', 'experience_years', 'practice_city_id', 'bio', 'accepts_instant']));
            $attributes['experience_years'] = $data['experience_years'] ?? $lawyer->experience_years;
            $lawyer->update([...$attributes, ...PracticeCourts::attributes($data)]);

            $this->auditService->record('lawyer.updated', LawyerProfile::class, $lawyer->id, $before,
                $lawyer->fresh()->only(array_keys($data)), auth()->user());
        });

        return redirect()->route('admin.lawyers.show', $lawyer)
            ->with('success', 'Lawyer profile updated.');
    }

    public function review(ReviewVerificationRequest $request, LawyerProfile $lawyer): RedirectResponse
    {
        $data = $request->validated();
        $this->adminService->reviewVerification(auth()->user(), $lawyer, $data['decision'], $data['notes'] ?? null);

        return back()->with('success', 'Verification decision recorded: '.str_replace('_', ' ', $data['decision']).'.');
    }

    public function toggleInstant(LawyerProfile $lawyer): RedirectResponse
    {
        $lawyer->update(['accepts_instant' => ! $lawyer->accepts_instant]);

        $this->auditService->record('lawyer.instant_toggled', LawyerProfile::class, $lawyer->id,
            ['accepts_instant' => ! $lawyer->accepts_instant], ['accepts_instant' => $lawyer->accepts_instant], auth()->user());

        return back()->with('success', 'Instant consultation availability updated.');
    }
}
