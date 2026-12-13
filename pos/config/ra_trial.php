<?php

/*
 * Public Repair Access website and free-trial signup (0322 brief, D-WEB-1 context).
 * Off by default. Staging switches it on; live stays off until the product owner approves.
 * The payment step only saves a card (Stripe Checkout "setup" mode, or the built-in
 * simulated card). Live Stripe keys are refused unless RA_TRIAL_LIVE_PAYMENTS is on.
 * Charging the saved card when the free month ends is a separate daily run
 * (ra:trial-billing), which does nothing until RA_TRIAL_BILLING_ENABLED is on.
 */
return [
    'enabled' => (bool) env('RA_TRIAL_SIGNUP_ENABLED', false),
    // Staging only: show verification / resume links on screen so a tester can continue without a real inbox.
    'show_test_links' => (bool) env('RA_TRIAL_SHOW_TEST_LINKS', false),
    // Mailer used for trial emails (verification, welcome). Staging uses "log" as the test sink.
    'mailer' => env('RA_TRIAL_MAILER'),
    // auto = Stripe test mode when the platform Stripe settings hold TEST keys, otherwise simulated.
    'gateway' => env('RA_TRIAL_GATEWAY', 'auto'),
    // Product owner request 13 Dec 2026: free month, then charge the saved card. Both off by default.
    'live_payments' => (bool) env('RA_TRIAL_LIVE_PAYMENTS', false),
    'billing_enabled' => (bool) env('RA_TRIAL_BILLING_ENABLED', false),
    // After a failed charge: try again this many days later (one entry per retry); then the plan is marked unpaid.
    'retry_days' => [3, 4],
    'monthly_pence' => (int) env('RA_TRIAL_MONTHLY_PENCE', 2000),
    'free_months' => 1,
    'terms_version' => '2026-12-10',
    'token_ttl_hours' => 48,
    'reserved_slugs' => ['admin', 'api', 'app', 'auth', 'billing', 'demo', 'features', 'help', 'login', 'logout', 'mail',
        'pos', 'pricing', 'register', 'repair-access', 'root', 'shop', 'signup', 'start-trial', 'staging', 'status',
        'support', 'super-admin', 'test', 'webmail', 'welcome', 'www'],
];
