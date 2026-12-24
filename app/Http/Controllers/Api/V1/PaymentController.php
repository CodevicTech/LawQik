<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CreatePaymentOrderRequest;
use App\Http\Requests\Api\V1\CreateServiceOrderPaymentRequest;
use App\Http\Requests\Api\V1\RefundRequest;
use App\Http\Requests\Api\V1\VerifyPaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Resources\RefundResource;
use App\Models\Consultation;
use App\Models\IdempotencyKey;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\ServiceOrder;
use App\Services\PaymentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService) {}

    public function store(CreatePaymentOrderRequest $request): JsonResponse
    {
        $consultation = Consultation::query()->findOrFail($request->validated('consultation_id'));
        $result = $this->paymentService->createOrder(
            $request->user(),
            $consultation,
            isset($request->validated()['method']) ? (string) $request->validated()['method'] : null,
            isset($request->validated()['coupon_code']) ? (string) $request->validated()['coupon_code'] : null,
        );

        return ApiResponse::success([
            'payment' => new PaymentResource($result['payment']),
            'checkout' => $result['checkout'],
        ], 'Payment order created.', [], 201);
    }

    public function storeForServiceOrder(CreateServiceOrderPaymentRequest $request, ServiceOrder $serviceOrder): JsonResponse
    {
        Gate::authorize('view', $serviceOrder);

        $result = $this->paymentService->createOrderForServiceOrder(
            $request->user(),
            $serviceOrder,
            isset($request->validated()['method']) ? (string) $request->validated()['method'] : null,
            isset($request->validated()['coupon_code']) ? (string) $request->validated()['coupon_code'] : null,
        );

        return ApiResponse::success([
            'payment' => new PaymentResource($result['payment']),
            'checkout' => $result['checkout'],
        ], 'Payment order created.', [], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $payments = Payment::query()
            ->with('consultation')
            ->withSum(['refunds as refunded_minor' => fn ($query) => $query->where('status', 'completed')], 'amount_minor')
            ->withSum(['refunds as processing_minor' => fn ($query) => $query->where('status', 'processing')], 'amount_minor')
            ->when(! $request->user()->hasAnyRole(['admin', 'finance']), fn ($query) => $query
                ->where('customer_id', $request->user()->id))
            ->latest()->orderByDesc('id')
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(PaymentResource::collection($payments)->response()->getData(true));
    }

    public function show(Payment $payment): JsonResponse
    {
        Gate::authorize('view', $payment);

        return ApiResponse::success(new PaymentResource($payment->load(['consultation', 'customer'])));
    }

    public function verify(
        Request $request,
        Payment $payment,
        VerifyPaymentRequest $formRequest,
    ): JsonResponse {
        $data = $formRequest->validated();
        $idempotencyKey = $this->idempotencyKey($request);
        $requestHash = $idempotencyKey === null
            ? null
            : hash('sha256', $request->method().'|'.$request->path().'|'.$request->getContent());

        if ($idempotencyKey !== null && $requestHash !== null) {
            $replay = $this->replayVerification($request, $idempotencyKey, $requestHash);

            if ($replay !== null) {
                return $replay;
            }
        }

        $payment = $this->paymentService->verify($request->user(), $payment, $data);
        $response = ApiResponse::success(new PaymentResource($payment), 'Payment verified.');

        if ($idempotencyKey !== null && $requestHash !== null && $response->getStatusCode() < 400) {
            IdempotencyKey::query()->firstOrCreate(
                ['user_id' => $request->user()->id, 'key' => $idempotencyKey],
                [
                    'endpoint' => $request->path(),
                    'request_hash' => $requestHash,
                    'response_status' => $response->getStatusCode(),
                    'response_body' => json_decode($response->getContent() ?: '{}', true) ?: [],
                    'expires_at' => now()->addDay(),
                ],
            );
        }

        return $response;
    }

    private function idempotencyKey(Request $request): ?string
    {
        $key = $request->header('Idempotency-Key');

        return is_string($key) && $key !== '' && strlen($key) <= 120 ? $key : null;
    }

    private function replayVerification(Request $request, string $key, string $requestHash): ?JsonResponse
    {
        $existing = IdempotencyKey::query()
            ->where('user_id', $request->user()->id)
            ->where('key', $key)
            ->first();

        if ($existing === null) {
            return null;
        }

        if ($existing->expires_at->isPast()) {
            $existing->delete();

            return null;
        }

        if ($existing->endpoint !== $request->path()) {
            return null;
        }

        if ($existing->request_hash !== $requestHash) {
            throw ApiException::conflict(
                'Idempotency-Key was already used with a different request.',
                'IDEMPOTENCY_CONFLICT',
            );
        }

        return response()->json($existing->response_body ?? [], $existing->response_status ?? 200);
    }

    public function refunds(Request $request): JsonResponse
    {
        $refunds = Refund::query()
            ->with('payment')
            ->when(! $request->user()->hasAnyRole(['admin', 'finance']), fn ($query) => $query
                ->where('requested_by', $request->user()->id)
                ->orWhereHas('payment', fn ($q) => $q->where('customer_id', $request->user()->id)))
            ->latest()->orderByDesc('id')
            ->paginate((int) config('api.pagination.default_per_page', 20));

        return ApiResponse::success(RefundResource::collection($refunds)->response()->getData(true));
    }

    public function refund(Request $request, RefundRequest $formRequest): JsonResponse
    {
        $data = $formRequest->validated();
        $payment = Payment::query()->findOrFail($data['payment_id']);

        if ($payment->customer_id !== $request->user()->id
            && ! $request->user()->hasAnyRole(['admin', 'finance'])) {
            throw ApiException::forbidden();
        }

        $refund = $this->paymentService->refund(
            $payment,
            (int) $data['amount_minor'],
            (string) $data['reason'],
            $request->user(),
        );

        return ApiResponse::success(new RefundResource($refund), 'Refund requested.', [], 201);
    }
}
