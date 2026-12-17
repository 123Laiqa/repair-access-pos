<?php

// SPT Manchester app dashboard inside the POS, under App Management (17 Dec WORK SPLIT note and SPT feature map).
// Read-only: the POS only ever sends GET requests to SPT's API. SPT stock stays read-only here.
// Off by default. The API address and token come from the server's environment only: never put them in code, Drive or chat.
// Each page reads one endpoint path. A page whose path is blank shows "Not connected" until SPT's API docs confirm it.

$csv = fn (string $key) => array_values(array_filter(array_map('intval', explode(',', (string) env($key, ''))), fn ($v) => $v > 0));

return [
    'enabled' => (bool) env('RA_SPT_DASHBOARD_ENABLED', false),
    // Only these POS shops see the dashboard (comma-separated shop ids).
    'shop_ids' => $csv('RA_SPT_DASHBOARD_SHOP_IDS'),
    'base_url' => env('RA_SPT_API_BASE_URL'),
    'token' => env('RA_SPT_API_TOKEN'),
    'timeout' => (int) env('RA_SPT_API_TIMEOUT', 8),
    'cache_seconds' => (int) env('RA_SPT_API_CACHE_SECONDS', 60),
    'page_size' => 50,

    // Page key => API path (relative to base_url). Blank until confirmed against SPT's API documentation.
    'endpoints' => [
        'dashboard' => env('RA_SPT_EP_DASHBOARD'),
        'users' => env('RA_SPT_EP_USERS'),
        'roles' => env('RA_SPT_EP_ROLES'),
        'brands' => env('RA_SPT_EP_BRANDS'),
        'devices' => env('RA_SPT_EP_DEVICES'),
        'models' => env('RA_SPT_EP_MODELS'),
        'products' => env('RA_SPT_EP_PRODUCTS'),
        'accessory-categories' => env('RA_SPT_EP_ACCESSORY_CATEGORIES'),
        'accessory-products' => env('RA_SPT_EP_ACCESSORY_PRODUCTS'),
        'price-lists' => env('RA_SPT_EP_PRICE_LISTS'),
        'product-pricing' => env('RA_SPT_EP_PRODUCT_PRICING'),
        'website-pricing' => env('RA_SPT_EP_WEBSITE_PRICING'),
        'app-content' => env('RA_SPT_EP_APP_CONTENT'),
        'push-notifications' => env('RA_SPT_EP_PUSH_NOTIFICATIONS'),
        'business-verification' => env('RA_SPT_EP_BUSINESS_VERIFICATION'),
        'device-logins' => env('RA_SPT_EP_DEVICE_LOGINS'),
        'app-customers' => env('RA_SPT_EP_APP_CUSTOMERS'),
        'referrals' => env('RA_SPT_EP_REFERRALS'),
        'orders' => env('RA_SPT_EP_ORDERS'),
        'delivery-types' => env('RA_SPT_EP_DELIVERY_TYPES'),
        'ads' => env('RA_SPT_EP_ADS'),
        'support-tickets' => env('RA_SPT_EP_SUPPORT_TICKETS'),
    ],
];
