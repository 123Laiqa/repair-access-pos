<?php

return [
    // Explicit shop-id allowlist. Never enable every shop implicitly.
    'local_enabled' => (bool) env('RA_POSTCODE_LOCAL_ENABLED', false),
    'local_shops' => (string) env('RA_POSTCODE_LOCAL_SHOPS', ''),
    'dataset_epoch' => (string) env('RA_POSTCODE_DATASET_EPOCH', '2026-12-28'),
    // Optional server-to-provider token; never expose in storefront JS, settings views or logs.
    'server_token' => (string) env('RA_POSTCODE_LOCAL_SERVER_TOKEN', ''),
];
