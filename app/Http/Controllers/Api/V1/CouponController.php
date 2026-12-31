<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ValidateCouponRequest;
use App\Models\Consultation;
use App\Models\PromotionalOffer;
use App\Models\ServiceOrder;
use App\Services\CouponService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function __construct(private readonly CouponService $couponService) {}

    public function assigned(Request $request): JsonResponse
    {
        $user = $request->user();
        $consultation = Consultation::where('customer_id', $user->id)->findOrFail($request->validate(['consultation_id' => ['required', 'integer']])['consultation_id']);
        $this->couponService->assertPaidConsultation($consultation);
        $offers = PromotionalOffer::where('metadata->recipient_id', (string) $user->id)->where('is_active', true)
            ->whereIn('applies_to_service', ['all', 'consultation'])->latest('id')->limit(50)->get();
        $codes = [];
        foreach ($offers as $offer) {
            try {
                $this->couponService->validate($offer->code, $user, 'consultation', $consultation->total_minor - $consultation->tax_minor, $consultation->category_id);
                $codes[] = ['code' => $offer->code, 'title' => $offer->title];
            } catch (ApiException $error) {
                if ($error->errorCode !== 'VALIDATION_FAILED') {
                    throw $error;
                }
            }
        }

        return ApiResponse::success($codes);
    }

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

            $this->couponService->assertPaidConsultation($consultation);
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

        if (isset($consultation)) {
            $preview['total_minor'] = $preview['final_minor'] === 0 ? 0 : $preview['final_minor'] + $consultation->tax_minor;
        }

        return ApiResponse::success($preview, 'Coupon applied.');
    }
}
