<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCustomerRequest;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Services\AdminService;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(
        private readonly AdminService $adminService,
        private readonly AuditService $auditService,
    ) {}

    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $status = $request->string('status')->toString();

        $customers = User::query()
            ->where('account_type', 'customer')
            ->with('customerProfile')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'ilike', '%'.$search.'%')
                    ->orWhere('email', 'ilike', '%'.$search.'%')
                    ->orWhere('phone_e164', 'ilike', '%'.$search.'%');
            }))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.customers.index', [
            'customers' => $customers,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('admin.customers.create', [
            'states' => State::query()->orderBy('name')->get(),
            'cities' => City::query()->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function store(StoreCustomerRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $customer = DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'account_type' => 'customer',
                'name' => $data['name'],
                'email' => $data['email'],
                'phone_e164' => $data['phone_e164'] ?? null,
                'password' => $data['password'],
                'status' => $data['status'] ?? 'active',
                'preferred_language' => $data['preferred_language'] ?? 'en',
                'timezone' => $data['timezone'] ?? 'UTC',
            ]);

            CustomerProfile::query()->create([
                'user_id' => $user->id,
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
                'address' => $data['address'] ?? null,
                'preferred_state_id' => $data['preferred_state_id'] ?? null,
                'preferred_city_id' => $data['preferred_city_id'] ?? null,
            ]);

            $role = Role::query()->where('name', 'customer')->firstOrFail();
            $user->roles()->attach($role->id, [
                'assigned_by' => auth()->id(),
                'assigned_at' => now(),
            ]);

            $this->auditService->record('customer.created', User::class, $user->id, null,
                ['email' => $user->email], auth()->user());

            return $user;
        });

        return redirect()->route('admin.customers.show', $customer)
            ->with('success', 'Customer created successfully.');
    }

    public function show(User $customer): View
    {
        $customer->load(['customerProfile.preferredState', 'customerProfile.preferredCity', 'roles', 'avatar'])
            ->loadCount(['consultationRequests', 'payments']);

        $consultations = DB::table('consultations as c')
            ->leftJoin('consultation_types as type', 'type.id', '=', 'c.consultation_type_id')
            ->leftJoin('lawyer_profiles as lawyer', 'lawyer.id', '=', 'c.lawyer_profile_id')
            ->where('c.customer_id', $customer->id)
            ->selectRaw("'consultation' as kind, c.id, c.public_id, c.status, c.created_at,
                coalesce(c.price_snapshot->'rules'->'custom_service'->>'title',
                    c.price_snapshot->'rules'->'document_review'->>'type', type.name, 'Consultation') as service,
                lawyer.id as advocate_id, lawyer.display_name as advocate");
        $services = DB::table('service_orders as s')->where('s.customer_id', $customer->id)
            ->selectRaw("'service' as kind, s.id, s.public_id, s.status, s.created_at, s.service_type as service, null::bigint as advocate_id, null::text as advocate");
        $orders = DB::query()->fromSub($consultations->unionAll($services), 'customer_orders')
            ->latest('created_at')->orderBy('kind')->orderByDesc('id')
            ->paginate(15, pageName: 'orders')->withQueryString()->fragment('orders');

        $paidConsultations = $customer->consultationRequests()->with(['consultationType', 'lawyerProfile'])
            ->whereHas('payments', fn ($query) => $query->whereIn('status', ['captured', 'partially_refunded', 'refunded', 'chargeback']))
            ->latest('id')->paginate(10, pageName: 'consultations')->withQueryString()->fragment('consultations');
        $payments = $customer->payments()->latest('id')->paginate(10, pageName: 'payments')
            ->withQueryString()->fragment('payments');

        $questions = request()->user()->hasRole('admin')
            ? DB::table('community_posts as post')->where('post.section', 'advice')->where('post.user_id', $customer->id)
                ->select('post.*')->selectSub(DB::table('community_responses')
                    ->whereColumn('post_id', 'post.id')->selectRaw('count(*)'), 'answer_count')
                ->latest('post.id')->paginate(10, pageName: 'questions')->withQueryString()->fragment('questions')
            : null;

        return view('admin.customers.show', compact('customer', 'orders', 'paidConsultations', 'payments', 'questions'));
    }

    public function edit(User $customer): View
    {
        $customer->load('customerProfile');

        return view('admin.customers.edit', [
            'customer' => $customer,
            'states' => State::query()->orderBy('name')->get(),
            'cities' => City::query()->orderBy('name')->limit(500)->get(),
        ]);
    }

    public function update(UpdateCustomerRequest $request, User $customer): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $customer): void {
            $before = $customer->only(['name', 'email', 'phone_e164']);
            $customer->update([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone_e164' => $data['phone_e164'] ?? null,
                'preferred_language' => $data['preferred_language'] ?? $customer->preferred_language,
                'timezone' => $data['timezone'] ?? $customer->timezone,
            ]);

            if (! empty($data['password'])) {
                $customer->update(['password' => $data['password']]);
            }

            $customer->customerProfile()->updateOrCreate(['user_id' => $customer->id], [
                'date_of_birth' => $data['date_of_birth'] ?? null,
                'gender' => $data['gender'] ?? null,
                'address' => $data['address'] ?? null,
                'preferred_state_id' => $data['preferred_state_id'] ?? null,
                'preferred_city_id' => $data['preferred_city_id'] ?? null,
            ]);

            $this->auditService->record('customer.updated', User::class, $customer->id, $before,
                $customer->fresh()->only(['name', 'email', 'phone_e164']), auth()->user());
        });

        return redirect()->route('admin.customers.show', $customer)
            ->with('success', 'Customer updated successfully.');
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $customer): RedirectResponse
    {
        $this->adminService->setUserStatus(auth()->user(), $customer, $request->string('status')->toString());

        return back()->with('success', 'Customer status updated.');
    }

    public function destroy(User $customer): RedirectResponse
    {
        $this->adminService->setUserStatus(auth()->user(), $customer, 'banned');

        return redirect()->route('admin.customers.index')
            ->with('success', 'Customer deactivated and access revoked.');
    }
}
