<?php

// Shared customer marketplace app (brief 0125, Option 1). Off by default: nothing is listed,
// no deep link resolves and the API returns 404 until this is switched on.
return [
    'enabled' => (bool) env('RA_CUSTOMER_MARKET_ENABLED', false),
    // Custom URL scheme the shared app registers; used by the deep-link page.
    'app_scheme' => env('RA_CUSTOMER_MARKET_APP_SCHEME', 'repairaccess'),
    // Sellers searched per cross-seller search (pilot scale).
    'search_sellers' => 25,
];
