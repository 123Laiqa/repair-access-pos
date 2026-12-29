<?php

return [
    // Explicit shop-id allowlist. Never enable every shop implicitly.
    'local_enabled' => (bool) env('RA_POSTCODE_LOCAL_ENABLED', false),
    'local_shops' => (string) env('RA_POSTCODE_LOCAL_SHOPS', ''),
    'dataset_epoch' => (string) env('RA_POSTCODE_DATASET_EPOCH', '2026-12-28'),
    // Optional server-to-provider token; never expose in storefront JS, settings views or logs.
    'server_token' => (string) env('RA_POSTCODE_LOCAL_SERVER_TOKEN', ''),
    // The selected host requires online collection payment. Default off means the provider is not available, never free collection.
    'collection_payment_enabled' => (bool) env('RA_COLLECTION_PAYMENT_ENABLED', false),
    'collection_payment_shop' => (int) env('RA_COLLECTION_PAYMENT_SHOP', 3),
    'collection_payment_host' => (string) env('RA_COLLECTION_PAYMENT_HOST', 'testweb.phonelabs.co.uk'),
    // Stripe Checkout Elements: staging/test mode only, separate exact host=shop opt-in.
    'inline_elements_enabled' => (bool) env('RA_COLLECTION_ELEMENTS_ENABLED', false),
    'inline_elements_pairs' => (string) env('RA_COLLECTION_ELEMENTS_PAIRS', ''),
];
