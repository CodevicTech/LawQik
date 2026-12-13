<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ValidateCouponRequest;
use App\Models\Consultation;
use App\Models\ServiceOrder;
use App\Services\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CouponController extends Controller
{
    public function __construct(private readonly CouponService $couponService) {}

    public function validateCoupon(ValidateCouponRequest $request): JsonResponse
    {
        $customer = $request->user();
        $service = $request->input('service');
        $amountMinor = (int) $request->input('amount_minor', 0);
        $categoryId = $request->filled('category_id') ? $request->integer('category_id') : null;

        if ($request->filled('consultation_id')) {
            $consultation = Consultation::query()->findOrFail($request->integer('consultation_id'));

            if ($consultation->customer_id !== $customer->id) {
                throw ApiException::forbidden('This consultation does not belong to you.');
            }

            $service = 'consultation';
            $amountMinor = (int) $consultation->total_minor - (int) $consultation->tax_minor;
            $categoryId = $consultation->category_id;
        } elseif ($request->filled('service_order_id')) {
            $serviceOrder = ServiceOrder::query()
                ->where('public_id', $request->input('service_order_id'))
                ->firstOrFail();

            if ($serviceOrder->customer_id !== $customer->id) {
                throw ApiException::forbidden('This order does not belong to you.');
            }

            $service = (string) $serviceOrder->service_type;
            $amountMinor = (int) $serviceOrder->total_minor - (int) $serviceOrder->tax_minor;
        }

        if (! is_string($service) || $service === '') {
            throw ApiException::validation(
                'Select the service this coupon is for.',
                ['service' => ['The service field is required.']],
            );
        }

        $preview = $this->couponService->preview(
            $request->validated('code'),
            $customer,
            $service,
            $amountMinor,
            $categoryId,
            (int) $request->input('quantity', 1),
        );

        return ApiResponse::success($preview, 'Coupon applied.');
    }
}
