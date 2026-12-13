<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewLawyerPriceRequest;
use App\Models\LawyerPriceChangeRequest;
use App\Services\LawyerPriceApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LawyerPriceRequestController extends Controller
{
    public function __construct(private readonly LawyerPriceApprovalService $priceRequests) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();

        $requests = LawyerPriceChangeRequest::query()
            ->with(['lawyerProfile.user', 'consultationType', 'reviewer'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.lawyer-price-requests.index', [
            'requests' => $requests,
            'status' => $status,
        ]);
    }

    public function review(ReviewLawyerPriceRequest $request, LawyerPriceChangeRequest $priceRequest): RedirectResponse
    {
        $data = $request->validated();
        $this->priceRequests->review(
            $request->user(),
            $priceRequest,
            (string) $data['decision'],
            isset($data['admin_notes']) && is_string($data['admin_notes']) && trim($data['admin_notes']) !== ''
                ? trim($data['admin_notes'])
                : null,
        );

        return back()->with('success', 'Lawyer price request '.($data['decision'] === 'approve' ? 'approved.' : 'rejected.'));
    }
}
