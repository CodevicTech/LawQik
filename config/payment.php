<?php

declare(strict_types=1);

return [
    'default_gateway' => env('PAYMENT_GATEWAY', 'stripe'),
    'currency' => env('PAYMENT_CURRENCY', 'INR'),
    'withdrawal_fee_bps' => (int) env('WITHDRAWAL_FEE_BPS', 0),
    'min_withdrawal_minor' => (int) env('MIN_WITHDRAWAL_MINOR', 10000),
    'checkout_methods' => ['upi', 'card', 'netbanking'],
    'webhook' => [
        'freshness_seconds' => (int) env('PAYMENT_WEBHOOK_FRESHNESS_SECONDS', 300),
        'allowed_events' => [
            'payment.authorized' => 'payment.authorized',
            'payment.captured' => 'payment.captured',
            'payment.failed' => 'payment.failed',
            'refund.processed' => 'refund.processed',
            'refund.failed' => 'refund.failed',
            'order.paid' => 'payment.captured',
            'payment_intent.succeeded' => 'payment.captured',
            'payment_intent.payment_failed' => 'payment.failed',
            'charge.refunded' => 'refund.processed',
            'charge.dispute.created' => 'chargeback',
            'chargeback' => 'chargeback',
            'chargeback.opened' => 'chargeback',
            'chargeback.closed' => 'chargeback',
        ],
    ],
    'gateways' => [
        'cashfree' => ['mode' => env('CASHFREE_MODE', 'sandbox'), 'app_id' => env('CASHFREE_APP_ID'), 'secret' => env('CASHFREE_SECRET_KEY')],
        'stripe' => [
            'key' => env('STRIPE_SECRET_KEY'),
            'publishable_key' => env('STRIPE_PUBLISHABLE_KEY'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
            'base_url' => env('STRIPE_BASE_URL', 'https://api.stripe.com/v1'),
        ],
        'razorpay' => [
            'key_id' => env('RAZORPAY_KEY_ID'),
            'key_secret' => env('RAZORPAY_KEY_SECRET'),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
            'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
        ],
    ],
];
