<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SubmitVerificationRequest;
use App\Http\Resources\LawyerProfileResource;
use App\Models\LawyerVerificationDocument;
use App\Services\ProfileService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    public function __construct(private readonly ProfileService $profileService) {}

    public function submit(SubmitVerificationRequest $request): JsonResponse
    {
        $profile = $this->profileService->submitVerification(
            $request->user(),
            $request->validated('documents', []),
        );

        return ApiResponse::success(
            new LawyerProfileResource($profile->load(['user', 'expertise', 'languages'])),
            'Verification documents submitted for review.',
        );
    }

    public function status(Request $request): JsonResponse
    {
        $profile = $request->user()->lawyerProfile()
            ->with(['verificationDocuments.attachment', 'user'])
            ->firstOrFail();

        $documents = $profile->verificationDocuments->map(fn (LawyerVerificationDocument $document): array => [
            'document_type' => $document->document_type,
            'status' => $document->status,
            'review_notes' => $document->review_notes,
            'file' => [
                'public_id' => $document->attachment?->public_id,
                'original_file_name' => $document->attachment?->original_file_name,
            ],
        ])->all();

        $types = collect($documents)->pluck('document_type')->all();

        return ApiResponse::success([
            'verification_status' => $profile->verification_status, 'is_active' => $profile->is_active,
            'approved_at' => $profile->approved_at,
            'documents' => $documents,
            'checklist' => [
                'identity_proof' => in_array('identity_proof', $types, true),
                'bar_certificate' => in_array('bar_certificate', $types, true),
                'education_certificate' => in_array('education_certificate', $types, true),
                'address_proof' => in_array('address_proof', $types, true),
            ],
        ]);
    }
}
