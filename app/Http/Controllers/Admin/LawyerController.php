<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewVerificationRequest;
use App\Http\Requests\Admin\UpdateLawyerRequest;
use App\Models\City;
use App\Models\ExpertiseSubcategory;
use App\Models\LawyerProfile;
use App\Models\State;
use App\Models\User;
use App\Services\AdminService;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function show(LawyerProfile $lawyer): View
    {
        $lawyer->load([
            'user',
            'practiceState',
            'practiceCity',
            'expertise.subcategory',
            'languages.language',
            'verificationDocuments.attachment',
            'wallet',
        ])->loadCount('consultations');

        return view('admin.lawyers.show', ['lawyer' => $lawyer]);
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
            'display_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', 'string', 'min:12', 'max:72'],
            'bar_registration_number' => ['nullable', 'string', 'max:100'],
            'experience_years' => ['nullable', 'integer', 'between:0,80'],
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
            'states' => State::query()->orderBy('name')->get(),
            'cities' => City::query()->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function update(UpdateLawyerRequest $request, LawyerProfile $lawyer): RedirectResponse
    {
        $data = $request->validated();
        $before = $lawyer->only(array_keys($data));

        $lawyer->update([
            'display_name' => $data['display_name'],
            'bar_registration_number' => $data['bar_registration_number'] ?? null,
            'bar_council' => $data['bar_council'] ?? null,
            'enrollment_year' => $data['enrollment_year'] ?? null,
            'experience_years' => $data['experience_years'] ?? null,
            'practice_state_id' => $data['practice_state_id'] ?? null,
            'practice_city_id' => $data['practice_city_id'] ?? null,
            'bio' => $data['bio'] ?? null,
            'accepts_instant' => (bool) ($data['accepts_instant'] ?? false),
        ]);

        $this->auditService->record('lawyer.updated', LawyerProfile::class, $lawyer->id, $before,
            $lawyer->fresh()->only(array_keys($data)), auth()->user());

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
