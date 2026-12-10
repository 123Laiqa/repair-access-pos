<?php

/*
 * Public Repair Access website and free-trial signup (0322 brief, D-WEB-1 context).
 * Off by default. Staging switches it on; live stays off until the product owner approves.
 * No real charge is ever taken here: the payment step only saves a payment method, in
 * Stripe TEST mode or with the built-in simulated card. Live Stripe keys are refused.
 */
return [
    'enabled' => (bool) env('RA_TRIAL_SIGNUP_ENABLED', false),
    // Staging only: show verification / resume links on screen so a tester can continue without a real inbox.
    'show_test_links' => (bool) env('RA_TRIAL_SHOW_TEST_LINKS', false),
    // Mailer used for trial emails (verification, welcome). Staging uses "log" as the test sink.
    'mailer' => env('RA_TRIAL_MAILER'),
    // auto = Stripe test mode when the platform Stripe settings hold TEST keys, otherwise simulated.
    'gateway' => env('RA_TRIAL_GATEWAY', 'auto'),
    'monthly_pence' => (int) env('RA_TRIAL_MONTHLY_PENCE', 2000),
    'free_months' => 1,
    'terms_version' => '2026-12-10',
    'token_ttl_hours' => 48,
    'reserved_slugs' => ['admin', 'api', 'app', 'auth', 'billing', 'demo', 'features', 'help', 'login', 'logout', 'mail',
        'pos', 'pricing', 'register', 'repair-access', 'root', 'shop', 'signup', 'start-trial', 'staging', 'status',
        'support', 'super-admin', 'test', 'webmail', 'welcome', 'www'],
];
