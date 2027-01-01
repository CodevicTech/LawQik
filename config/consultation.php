<?php

declare(strict_types=1);

return [
    'fast_dispatch' => (bool) env('FAST_CONSULTATION_DISPATCH', false),
    'fast_offer_ttl_seconds' => (int) env('FAST_CONSULTATION_OFFER_TTL', 180),
    'automatic_offer_ttl_seconds' => (int) env('AUTOMATIC_CONSULTATION_OFFER_TTL', 0),
    'offer_ttl_seconds' => (int) env('OFFER_TTL_SECONDS', 30),
    'wait_decision_ttl_seconds' => (int) env('WAIT_DECISION_TTL_SECONDS', 45),
    'wait_hold_seconds' => (int) env('WAIT_HOLD_SECONDS', 120),
    'max_offers_per_consultation' => (int) env('MAX_OFFERS_PER_CONSULTATION', 5),
    'assignment_timeout_seconds' => (int) env('ASSIGNMENT_TIMEOUT_SECONDS', 180),
    'instant_call_start_timeout_seconds' => (int) env('INSTANT_CALL_START_TIMEOUT_SECONDS', 90),
    'max_concurrent_consultations' => (int) env('MAX_CONCURRENT_CONSULTATIONS', 3),
    'presence_ttl_seconds' => (int) env('PRESENCE_TTL_SECONDS', 90),
    'assignment' => [
        'max_attempts' => (int) env('ASSIGNMENT_MAX_ATTEMPTS', (int) env('MAX_OFFERS_PER_CONSULTATION', 5)),
        'lawyer_response_timeout_seconds' => (int) env('LAWYER_RESPONSE_TIMEOUT_SECONDS', (int) env('OFFER_TTL_SECONDS', 30)),
        'customer_wait_timeout_seconds' => (int) env('CUSTOMER_WAIT_TIMEOUT_SECONDS', (int) env('WAIT_DECISION_TTL_SECONDS', 45)),
        'auto_reassign_enabled' => (bool) env('ASSIGNMENT_AUTO_REASSIGN_ENABLED', true),
        'priority' => (int) env('ASSIGNMENT_PRIORITY', 0),
        'refund_rules' => [
            'refund_on_assignment_failure' => (bool) env('ASSIGNMENT_REFUND_ON_FAILURE', true),
        ],
    ],
    'scoring' => [
        'exact_subcategory' => 40,
        'category_fallback' => 15,
        'jurisdiction' => 20,
        'load' => 10,
        'rating' => 8,
        'response_speed' => 5,
        'language' => 2,
        'jitter_max' => 3,
        'preferred_lawyer' => 100,
    ],
];
