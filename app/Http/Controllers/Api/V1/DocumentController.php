<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UploadDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Models\Attachment;
use App\Models\LawyerVerificationDocument;
use App\Services\DocumentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $documentService) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $attachments = Attachment::query()
            ->where('uploaded_by', $user->id)
            ->latest()
            ->paginate((int) config('api.pagination.default_per_page', 20));

        $verificationStates = LawyerVerificationDocument::query()
            ->whereIn('attachment_id', $attachments->pluck('id')->all())
            ->get()
            ->keyBy('attachment_id');

        return ApiResponse::success($attachments->through(function (Attachment $attachment) use ($verificationStates): array {
            $attachment->setAttribute('signedUrl', $this->documentService->signedUrl($attachment));
            $data = (new DocumentResource($attachment))->toArray(request());
            $verification = $verificationStates->get($attachment->id);
            $data['verification'] = $verification === null ? null : [
                'document_type' => $verification->document_type,
                'status' => $verification->status,
                'review_notes' => $verification->review_notes,
            ];

            return $data;
        })->toArray());
    }

    public function store(UploadDocumentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $metadata = [
            'attachable_type' => $data['attachable_type'] ?? null,
            'attachable_id' => $data['attachable_id'] ?? null,
        ];

        $attachment = $this->documentService->upload(
            $request->user(),
            $request->file('file'),
            (string) $data['purpose'],
            $metadata,
        );

        if (isset($data['document_type']) && $request->user()->lawyerProfile !== null) {
            LawyerVerificationDocument::query()->updateOrCreate(
                [
                    'lawyer_profile_id' => $request->user()->lawyerProfile->id,
                    'attachment_id' => $attachment->id,
                    'document_type' => $data['document_type'],
                ],
                [
                    'document_number_enc' => $data['document_number'] ?? null,
                    'issued_on' => $data['issued_on'] ?? null,
                    'expires_on' => $data['expires_on'] ?? null,
                    'status' => 'pending',
                ],
            );
        }

        $attachment->setAttribute('signedUrl', $this->documentService->signedUrl($attachment));

        return ApiResponse::success(new DocumentResource($attachment), 'Document uploaded.', [], 201);
    }

    public function show(Attachment $document): JsonResponse
    {
        Gate::authorize('view', $document);
        $document->setAttribute('signedUrl', $this->documentService->signedUrl($document));

        return ApiResponse::success(new DocumentResource($document));
    }

    public function download(Attachment $document, Request $request)
    {
        if ($request->has('signature')) {
            if (! $request->hasValidSignature()) {
                throw ApiException::forbidden('This download link has expired.');
            }
        } else {
            Gate::authorize('view', $document);
        }

        return $this->documentService->download($document);
    }

    public function destroy(Attachment $document): JsonResponse
    {
        Gate::authorize('delete', $document);
        $this->documentService->delete($document);

        return ApiResponse::success(null, 'Document deleted.');
    }
}
