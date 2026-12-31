<?php

return [
    // Never permits live charges; all clients use provider test/sandbox credentials.
    'sandbox_enabled' => env('PAYMENTS_SANDBOX_ENABLED', false),
    'stripe' => [
        'account' => env('STRIPE_SANDBOX_ACCOUNT'),
        'secret' => env('STRIPE_TEST_SECRET'),
        'webhook_secret' => env('STRIPE_TEST_WEBHOOK_SECRET'),
    ],
    'paypal' => [
        'account' => env('PAYPAL_SANDBOX_ACCOUNT'),
        'client_id' => env('PAYPAL_SANDBOX_CLIENT_ID'),
        'secret' => env('PAYPAL_SANDBOX_CLIENT_SECRET'),
        'webhook_id' => env('PAYPAL_SANDBOX_WEBHOOK_ID'),
    ],
    'razorpay' => [
        'account' => env('RAZORPAY_SANDBOX_ACCOUNT'),
        'key' => env('RAZORPAY_TEST_KEY'),
        'secret' => env('RAZORPAY_TEST_SECRET'),
        'webhook_secret' => env('RAZORPAY_TEST_WEBHOOK_SECRET'),
    ],
];
