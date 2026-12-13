<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreateDocumentAnalysisOrderRequest;
use App\Http\Requests\Api\V1\UploadAnalysisDocumentRequest;
use App\Http\Resources\DocumentAnalysisOrderResource;
use App\Http\Resources\DocumentAnalysisResultResource;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\ServiceOrderResource;
use App\Models\Attachment;
use App\Models\DocumentAnalysisOrder;
use App\Services\DocumentAnalysisService;
use App\Services\DocumentService;
use App\Services\ServiceFeeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentAnalysisController extends Controller
{
    public function __construct(
        private readonly DocumentAnalysisService $documentAnalysisService,
        private readonly DocumentService $documentService,
        private readonly ServiceFeeService $serviceFeeService,
    ) {}

    public function fees(): JsonResponse
    {
        return ApiResponse::success([
            'ai_only' => $this->serviceFeeService->quote('document_analysis'),
            'with_advocate_review' => $this->serviceFeeService->quote('document_analysis_review'),
        ]);
    }

    public function storeDocument(UploadAnalysisDocumentRequest $request): JsonResponse
    {
        $attachment = $this->documentService->upload(
            $request->user(),
            $request->file('file'),
            'document_analysis',
            ['attachable_type' => DocumentAnalysisOrder::class],
        );

        return ApiResponse::success(new DocumentResource($attachment), 'Document uploaded.', [], 201);
    }

    public function store(CreateDocumentAnalysisOrderRequest $request): JsonResponse
    {
        $attachment = Attachment::query()
            ->where('public_id', $request->validated('attachment_public_id'))
            ->firstOrFail();

        $result = $this->documentAnalysisService->createOrder(
            $request->user(),
            $attachment,
            (string) $request->validated('language', 'en'),
            (bool) $request->validated('lawyer_review_requested', false),
            $request->validated('coupon_code'),
        );

        return ApiResponse::success([
            'document_analysis_order' => new DocumentAnalysisOrderResource($result['order']),
            'service_order' => new ServiceOrderResource($result['order']->serviceOrder),
            'payment' => new PaymentResource($result['payment']),
            'checkout' => $result['checkout'],
        ], 'Document analysis order created.', [], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $orders = $this->documentAnalysisService->listForUser($request->user());

        return ApiResponse::success(
            DocumentAnalysisOrderResource::collection($orders)->response()->getData(true),
        );
    }

    public function lawyerQueue(Request $request): JsonResponse
    {
        return ApiResponse::success(
            DocumentAnalysisOrderResource::collection(
                $this->documentAnalysisService->listForLawyer($request->user()),
            )->response()->getData(true),
        );
    }

    public function show(Request $request, DocumentAnalysisOrder $order): JsonResponse
    {
        return ApiResponse::success(
            new DocumentAnalysisOrderResource($this->documentAnalysisService->show($request->user(), $order)),
        );
    }

    public function report(Request $request, DocumentAnalysisOrder $order): JsonResponse
    {
        $this->documentAnalysisService->show($request->user(), $order);
        $result = $order->result;

        if ($result === null) {
            throw ApiException::notFound('No report is available for this analysis.');
        }

        return ApiResponse::success(new DocumentAnalysisResultResource($result));
    }

    public function reportDownload(DocumentAnalysisOrder $order): StreamedResponse
    {
        $result = $order->result;

        if ($result === null || ! $result->extracted_text_path) {
            abort(404);
        }

        $disk = Storage::disk((string) config('document.disk', 'private'));

        if (! $disk->exists($result->extracted_text_path)) {
            abort(404);
        }

        return response()->streamDownload(function () use ($disk, $result): void {
            echo $disk->get($result->extracted_text_path);
        }, 'analysis-'.$order->public_id.'.txt', ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public function signedReport(Request $request, DocumentAnalysisOrder $order): JsonResponse
    {
        $this->documentAnalysisService->show($request->user(), $order);

        return ApiResponse::success([
            'url' => $this->documentAnalysisService->signedReportUrl($order),
        ]);
    }

    public function review(Request $request, DocumentAnalysisOrder $order): JsonResponse
    {
        $result = $this->documentAnalysisService->markAdvocateReviewed($order, $request->user());

        return ApiResponse::success(
            new DocumentAnalysisResultResource($result),
            'Analysis reviewed by an advocate.',
        );
    }

    public function cancel(Request $request, DocumentAnalysisOrder $order): JsonResponse
    {
        $result = $this->documentAnalysisService->cancel(
            $request->user(),
            $order,
            (string) $request->input('reason', 'Cancelled by customer.'),
        );

        return ApiResponse::success(
            new DocumentAnalysisOrderResource($result),
            'Analysis cancelled.',
        );
    }

    public function destroyReport(Request $request, DocumentAnalysisOrder $order): JsonResponse
    {
        $this->documentAnalysisService->show($request->user(), $order);
        $this->documentAnalysisService->deleteReport($order);

        return ApiResponse::success(null, 'Private report deleted.');
    }
}
