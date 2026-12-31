<?php

return [
    // The current storefront catalogue is denominated in USD. No conversion is performed.
    // Do not change this without migrating the catalogue prices.
    'currency' => 'USD',
    'phase2_test_rules' => env('CHECKOUT_TEST_RULES', false),
    'atomic_sandbox' => env('CHECKOUT_ATOMIC_SANDBOX', false),
];
