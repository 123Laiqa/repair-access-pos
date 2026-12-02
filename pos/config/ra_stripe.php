<?php

return [
    // A separate explicit gate protects old saved keys/settings. No release or
    // settings save enables either switch automatically.
    'checkout_enabled' => env('RA_STRIPE_CHECKOUT_ENABLED', false),
    'live_enabled' => env('RA_STRIPE_LIVE_PAYMENTS_ENABLED', false),
    'mode' => env('RA_STRIPE_MODE', 'test'),
    // Outside the PHPUnit memory database, test-mode posting requires this
    // exact isolated database name AND a local/testing/staging environment.
    // An APP_ENV label alone never authorizes simulated sales in a database.
    'sandbox_database' => env('RA_STRIPE_SANDBOX_DATABASE'),
];
