<?php

// Batch 8: IMEI checks and WooCommerce stock sync. Every switch is off until the owner approves it.
return [
    'imei_checks_enabled' => (bool) env('RA_IMEI_CHECKS', false),
    // Only the test double exists until a provider (for example CheckMEND) is chosen and its API documents are in hand.
    'imei_provider' => env('RA_IMEI_PROVIDER', 'fake'),
    'imei_daily_limit' => (int) env('RA_IMEI_DAILY_LIMIT', 50),
    // What a shop is charged per check, recorded on each check for billing. Set in Super Admin once the provider cost is known.
    'imei_price_pence' => (int) env('RA_IMEI_PRICE_PENCE', 0),

    'woocommerce_enabled' => (bool) env('RA_WOOCOMMERCE', false),
    'woocommerce_timeout_seconds' => 15,
    'woocommerce_batch' => 50,
    // Bring paid web orders (WooCommerce status "processing") into the POS. Needs RA_WOOCOMMERCE too.
    'woocommerce_orders' => (bool) env('RA_WOOCOMMERCE_ORDERS', false),
];
