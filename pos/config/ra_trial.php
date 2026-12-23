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
    // The public sales website's files get the shop website price from the POS (free mode and the Super Admin price).
    'sales_site_price' => (bool) env('RA_SALES_SITE_PRICE', false),
    'sales_site_dir' => env('RA_SALES_SITE_DIR') ?: dirname(base_path()).'/public_html/site',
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
    // 18 Dec build list item 10: shops that signed up while Keep it free was on can save a card (Stripe Checkout in
    // setup mode: nothing is charged) on Plan and billing, ready for when Keep it free is switched off.
    'add_card_step' => (bool) env('RA_ADD_CARD_STEP', false),
    // After a failed charge: try again this many days later (one entry per retry); then the plan is marked unpaid.
    'retry_days' => [3, 4],
    'monthly_pence' => (int) env('RA_TRIAL_MONTHLY_PENCE', 2000),
    'free_months' => 1,
    // Brief 14 Dec (03:39) for new direct shops ('advance_v2'): 30 free days; cancel in the first 7 days and pay nothing;
    // otherwise £20 is collected on day 8 in advance for days 31–60 (refunded once if cancelled within the first 30 days);
    // renewals are collected 10 days before each period and a failure is retried every 5 days while still due;
    // after the trial, cancellation needs 30 days' notice. Existing plans keep 'monthly_v1'.
    'schedule' => env('RA_TRIAL_SCHEDULE', 'advance_v2'),
    'trial_days' => 30,
    'no_charge_days' => 7,
    'period_days' => 30,
    'renewal_lead_days' => 10,
    'retry_every_days' => 5,
    'notice_days' => 30,
    // Owner, 18 Dec 2026: no payment is taken until the shop is delivered to the customer, and the trial starts on the
    // delivery day. When on, every new shop's plan waits for a delivered date that a Super Admin sets
    // (Super Admin > Billing > Shop delivery); before that date there is no trial countdown, no charge and no suspension.
    // Off by default. A plan already held keeps waiting even if this is turned off, so nothing is charged by surprise.
    'start_on_delivery' => (bool) env('RA_TRIAL_START_ON_DELIVERY', false),
    // Version of the payment-step wording used while start_on_delivery is on (needs the owner's approval before use).
    'terms_version_delivery' => '2026-12-18',
    // Core POS plans an owner can move between in Manage Subscriptions. Only one exists today.
    'core_plans' => ['pos_monthly' => ['name' => 'Repair Access POS', 'monthly_pence' => (int) env('RA_TRIAL_MONTHLY_PENCE', 2000)]],
    'terms_version' => '2026-12-10',
    // Version of the advance_v2 trial terms (brief 14 Dec 03:39; approved by Abbas, Dot's note 17 Dec). Stored with each signup.
    'terms_version_advance' => '2026-12-14',
    'token_ttl_hours' => 48,
    'reserved_slugs' => ['admin', 'api', 'app', 'auth', 'billing', 'demo', 'features', 'help', 'login', 'logout', 'mail',
        'pos', 'pricing', 'register', 'repair-access', 'root', 'shop', 'signup', 'start-trial', 'staging', 'status',
        'support', 'super-admin', 'test', 'webmail', 'welcome', 'www'],
];
