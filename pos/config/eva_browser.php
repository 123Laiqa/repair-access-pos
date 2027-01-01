<?php

// All amounts are integer micro-USD, all durations milliseconds. Lifetime limits, no automatic reset.
return [
    'enabled' => env('EVA_BROWSER_ENABLED', false),
    'credit_confirmed' => env('EVA_BROWSER_CREDIT_CONFIRMED', false),
    'tab' => env('EVA_BROWSER_TAB', false),
    'cloud' => env('EVA_BROWSER_CLOUD', false),
    'provider' => env('EVA_BROWSER_PROVIDER', ''),
    'python' => env('EVA_BROWSER_PYTHON', ''),
    'global' => (int) env('EVA_BROWSER_GLOBAL_MICRO_USD', 0),
    'crm' => (int) env('EVA_BROWSER_CRM_RESERVE_MICRO_USD', 0),
    'ms' => (int) env('EVA_BROWSER_GLOBAL_MS', 0),
    // Shop ID => {budget,ms,tab_url,cloud_url}. Only explicitly authorized exact HTTPS pages.
    'shops' => json_decode((string) env('EVA_BROWSER_SHOPS_JSON', '{}'), true) ?: [],
];
