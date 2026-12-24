<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReviewDocumentRequest;
use App\Http\Requests\Admin\ReviewVerificationRequest;
use App\Models\LawyerProfile;
use App\Models\LawyerVerificationDocument;
use App\Models\VerificationReview;
use App\Services\AdminService;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VerificationController extends Controller
{
    public function __construct(
        private readonly AdminService $adminService,
        private readonly AuditService $auditService,
    ) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = $request->string('q')->toString();

        $profiles = LawyerProfile::query()
            ->with(['user', 'verificationDocuments'])
            ->whereIn('verification_status', ['draft', 'submitted', 'under_review', 'needs_correction', 'approved', 'suspended', 'rejected', 'revoked'])
            ->when($status !== '', fn ($query) => $query->where('verification_status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('display_name', 'ilike', '%'.$search.'%')
                    ->orWhere('bar_registration_number', 'ilike', '%'.$search.'%')
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('email', 'ilike', '%'.$search.'%'));
            }))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.verifications.index', [
            'profiles' => $profiles,
            'status' => $status,
            'search' => $search,
        ]);
    }

    public function show(LawyerProfile $lawyer): View
    {
        $lawyer->load(['user', 'verificationDocuments.attachment', 'verificationDocuments.reviewer', 'user.roles']);
        $reviews = VerificationReview::query()
            ->with('reviewer')
            ->where('lawyer_profile_id', $lawyer->id)
            ->latest()
            ->get();

        return view('admin.verifications.show', [
            'lawyer' => $lawyer,
            'reviews' => $reviews,
        ]);
    }

    public function review(ReviewVerificationRequest $request, LawyerProfile $lawyer): RedirectResponse
    {
        $data = $request->validated();
        $this->adminService->reviewVerification(auth()->user(), $lawyer, $data['decision'], $data['notes'] ?? null);

        return redirect()->route('admin.verifications.index')
            ->with('success', 'Lawyer '.str_replace('_', ' ', $data['decision']).' successfully.');
    }

    public function reviewDocument(ReviewDocumentRequest $request, LawyerVerificationDocument $document): RedirectResponse
    {
        $data = $request->validated();
        $before = ['status' => $document->status, 'review_notes' => $document->review_notes];

        $document->update([
            'status' => $data['status'],
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'review_notes' => $data['review_notes'] ?? null,
        ]);

        $this->auditService->record('verification.document_reviewed', LawyerVerificationDocument::class, $document->id,
            $before, ['status' => $document->status, 'review_notes' => $document->review_notes], auth()->user());

        return back()->with('success', 'Document status updated.');
    }
}
