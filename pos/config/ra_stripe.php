<?php

return [
    // A separate explicit gate protects old saved keys/settings. No release or
    // settings save enables either switch automatically.
    'checkout_enabled' => env('RA_STRIPE_CHECKOUT_ENABLED', false),
    'live_enabled' => env('RA_STRIPE_LIVE_PAYMENTS_ENABLED', false),
    'mode' => env('RA_STRIPE_MODE', 'test'),
    // Retail website checkout on the shop's own Stripe account (owner, 21 Dec 2026). Off by default.
    'website_checkout' => env('RA_STRIPE_WEBSITE_CHECKOUT', false),
    // Apple Pay and Google Pay switches in Website Management (owner, 22 Dec 2026). Off: each shop's Stripe account decides, as before.
    'website_wallets' => env('RA_STRIPE_WEBSITE_WALLETS', false),
    // Outside the PHPUnit memory database, test-mode posting requires this
    // exact isolated database name AND a local/testing/staging environment.
    // An APP_ENV label alone never authorizes simulated sales in a database.
    'sandbox_database' => env('RA_STRIPE_SANDBOX_DATABASE'),
];
