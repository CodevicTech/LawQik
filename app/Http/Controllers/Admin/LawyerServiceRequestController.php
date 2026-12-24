<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LawyerProfile;
use App\Models\LawyerServiceRequest;
use App\Services\AuditService;
use App\Services\LawyerServiceApproval;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LawyerServiceRequestController extends Controller
{
    public function index(Request $request, LawyerServiceApproval $approval): View
    {
        $requests = LawyerServiceRequest::query()->with('lawyerProfile')
            ->when($request->integer('lawyer_profile_id') > 0, fn ($query) => $query->where('lawyer_profile_id', $request->integer('lawyer_profile_id')))
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->latest('updated_at')->paginate(25)->withQueryString();
        $services = $requests->getCollection()->pluck('service_key')->unique()
            ->mapWithKeys(fn ($key) => [$key => $approval->resolve($key)]);

        return view('admin.lawyer-service-requests.index', compact('requests', 'services'));
    }

    public function review(Request $request, LawyerServiceRequest $serviceRequest, LawyerServiceApproval $approval): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['required_if:decision,rejected', 'nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $serviceRequest, $approval, $data): void {
            $profile = LawyerProfile::query()->lockForUpdate()->findOrFail($serviceRequest->lawyer_profile_id);
            $row = LawyerServiceRequest::query()->lockForUpdate()->findOrFail($serviceRequest->id);
            if ($row->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This request has already been reviewed.']);
            }
            if ($data['decision'] === 'approved') {
                $service = $approval->resolve($row->service_key);
                if (! $service) {
                    throw ValidationException::withMessages(['decision' => 'This service is no longer available.']);
                }
                $profile->expertise()->updateOrCreate(
                    ['subcategory_id' => $service['area']],
                    ['is_active' => true],
                );
                $preferences = array_filter($profile->offered_service_ids ?? [], fn ($id) => $id !== 'disabled:'.$row->service_key);
                if ($service['fee'] !== null) {
                    $preferences[] = $service['fee'];
                }
                $profile->blocked_services = array_values(array_diff($profile->blocked_services ?? [], [$row->service_key]));
                $profile->update(['offered_service_ids' => array_values(array_unique($preferences, SORT_REGULAR))]);
            }
            $row->update([
                'status' => $data['decision'],
                'reason' => $data['reason'] ?? null,
                'reviewed_by' => $request->user()->id,
            ]);
            app(AuditService::class)->record('lawyer.service_reviewed',
                LawyerServiceRequest::class, $row->id, ['status' => 'pending'],
                ['service_key' => $row->service_key, 'status' => $row->status, 'reason' => $row->reason], $request->user());
            app(NotificationService::class)->notify(
                $profile->user, 'lawyer.service_reviewed', 'Service request reviewed',
                'Open Services I offer to view the decision.', ['service_key' => $row->service_key],
            );
        });

        return back()->with('success', 'Lawyer service request reviewed.');
    }
}
