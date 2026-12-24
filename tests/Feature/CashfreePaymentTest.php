<?php

namespace Tests\Feature;

use App\Exceptions\ApiException;
use App\Models\Consultation;
use App\Models\ConsultationType;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Http;

class CashfreePaymentTest extends AdminTestCase
{
    public function test_cashfree_checkout_and_webhooks(): void
    {
        $admin = $this->adminUser();
        $this->actingAs($admin)->get(route('admin.api-settings.index'))->assertOk()->assertSee('Cashfree App ID');
        $this->put(route('admin.api-settings.update'), ['settings' => ['payments' => ['default_gateway' => 'cashfree', 'cashfree_mode' => 'sandbox', 'cashfree_app_id' => 'testid', 'cashfree_secret' => 'local_test_secret']]])->assertRedirect();
        $this->assertSame('cashfree', config('payment.default_gateway'));
        $this->get(route('admin.api-settings.index'))->assertDontSee('local_test_secret');
        $customer = $this->userWithRoles(['customer'], ['phone_e164' => '+919000000001']);
        $profile = $this->lawyerProfile($this->userWithRoles(['lawyer']));
        $area = $this->expertiseFor($profile);
        $order = Consultation::create(['customer_id' => $customer->id, 'consultation_type_id' => ConsultationType::where('code', 'chat')->firstOrFail()->id,
            'category_id' => $area->category_id, 'subcategory_id' => $area->id, 'mode' => 'instant', 'status' => 'pending_payment', 'expected_duration_minutes' => 30,
            'price_snapshot' => ['rules' => ['custom_service' => ['document_drafting' => true]], 'base_minor' => 99900],
            'total_minor' => 99900, 'currency' => 'INR', 'metadata' => ['custom_service_id' => 42]]);
        $amount = 1;
        $id = null;
        Http::preventStrayRequests();
        Http::fake(function ($req) use (&$id, &$amount) {
            $this->assertTrue($req->hasHeader('x-client-id', 'testid'));
            if ($req->url() === 'https://sandbox.cashfree.com/pg/orders') {
                $id = $req['order_id'];
                $this->assertEquals(999, $req['order_amount']);

                return Http::response(['order_id' => $id, 'payment_session_id' => 'session_test']);
            }
            if (str_ends_with($req->url(), '/refunds')) {
                return Http::response(['order_id' => $id, 'refund_id' => $req['refund_id'], 'refund_status' => 'PENDING']);
            }
            $this->assertSame("https://sandbox.cashfree.com/pg/orders/$id/payments", $req->url());

            return Http::response([['order_id' => $id, 'cf_payment_id' => 87654, 'payment_amount' => $amount, 'payment_currency' => 'INR', 'payment_status' => 'SUCCESS']]);
        });
        $service = app(PaymentService::class);
        $result = $service->createOrder($customer, $order);
        $this->assertSame('cashfree_order', $result['checkout']['type']);
        $payment = $result['payment'];
        try {
            $service->verify($customer, $payment, ['provider_order_id' => 'wrong']);
            $this->fail('Mismatched amount accepted');
        } catch (ApiException $e) {
            $this->assertSame('pending', $payment->fresh()->status);
        }
        $amount = 999;
        $body = ['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'data' => ['order' => ['order_id' => $id], 'payment' => ['payment_status' => 'SUCCESS', 'cf_payment_id' => 87654]]];
        $this->webhook($body, false)->assertStatus(400);
        $this->webhook($body)->assertStatus(202);
        $this->assertSame('captured', $payment->refresh()->status);
        $this->assertSame('87654', $payment->provider_payment_id);
        $this->webhook($body)->assertOk();
        $refund = $service->refund($payment, 10000, 'test', $admin);
        $this->assertSame('processing', $refund->status);
        $this->assertSame('captured', $payment->refresh()->status);
        $this->webhook(['type' => 'REFUND_STATUS_WEBHOOK', 'data' => ['refund' => ['refund_id' => $refund->provider_refund_id, 'order_id' => $id, 'cf_payment_id' => 87654, 'refund_amount' => 100, 'refund_status' => 'SUCCESS']]])->assertStatus(202);
        $this->assertSame('completed', $refund->refresh()->status);
        $this->assertSame('partially_refunded', $payment->refresh()->status);
    }

    private function webhook($data, $valid = true)
    {
        $raw = json_encode($data);
        $ts = (string) now()->getTimestampMs();
        $signature = base64_encode(hash_hmac('sha256', $ts.$raw, 'local_test_secret', true));

        return $this->call('POST', '/api/v1/webhooks/payments/cashfree', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_X_WEBHOOK_SIGNATURE' => $valid ? $signature : 'invalid'], $raw);
    }
}
