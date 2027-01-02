<?php

// SPT Manchester's app admin inside the POS ("App dashboard"), matching admin.sptmanchester.co.uk page for page.
// Off by default. Changes (order status, approvals, customer status/discount, ticket replies, push broadcast) need
// RA_SPT_WRITES_ENABLED=true as well; stock and catalogue edits are not offered yet.
// The API address and the POS's own SPT admin sign-in come from the server's environment only: never code, Drive or chat.
// Endpoint paths default to SPT's documented API (SPT Dashboard API 1.0.0); RA_SPT_EP_* only overrides one.

$csv = fn (string $key) => array_values(array_filter(array_map('intval', explode(',', (string) env($key, ''))), fn ($v) => $v > 0));

return [
    'enabled' => (bool) env('RA_SPT_DASHBOARD_ENABLED', false),
    // Only these POS shops see the dashboard (comma-separated shop ids).
    'shop_ids' => $csv('RA_SPT_DASHBOARD_SHOP_IDS'),
    // Our own test shop: the same pages with made-up records (RaSptSample). Never contacts SPT.
    'sample_shop_ids' => $csv('RA_SPT_SAMPLE_SHOP_IDS'),
    'base_url' => env('RA_SPT_API_BASE_URL'),
    'writes_enabled' => (bool) env('RA_SPT_WRITES_ENABLED', false),
    // SPT's service can also turn down, correct and delete a shop waiting for approval. Only once those addresses are on SPT's server.
    'verify_steps' => (bool) env('RA_SPT_VERIFY_STEPS', false),
    // Spreadsheet-style price grid for every shop (SPT's allowlisted shops have it whenever the dashboard is on).
    'price_grid_all_shops' => (bool) env('RA_PRICE_GRID_ENABLED', false),
    // Two-way sync of linked products (stock, name, SKU, shown, prices) between the POS and SPT. Needs writes_enabled too.
    'sync_enabled' => (bool) env('RA_SPT_SYNC_ENABLED', false),
    // Also send POS price changes to SPT's App channel (SPT then tells app users that prices changed). Off: Web channel only.
    'sync_app_prices' => (bool) env('RA_SPT_SYNC_APP_PRICES', false),
    // The POS signs in to SPT with its own SPT admin account and keeps the session until it expires (SPT: 1 day).
    'admin_email' => env('RA_SPT_ADMIN_EMAIL'),
    'admin_password' => env('RA_SPT_ADMIN_PASSWORD'),
    // Or a fixed admin token instead of the sign-in (short-lived on SPT, so for testing only).
    'token' => env('RA_SPT_API_TOKEN'),
    // Show customer emails and phone numbers partly hidden (default) or in full.
    'mask_contacts' => (bool) env('RA_SPT_MASK_CONTACTS', true),
    // SPT website designs (POS > Old dashboard > Website designs). The section switches are always saveable.
    // Putting a design on sptmanchester.co.uk (and undo) also needs this switch. The site's spt-apply.php carries out a confirmed request.
    'site_switch_enabled' => (bool) env('RA_SPT_SITE_SWITCH_ENABLED', false),
    // How often each part is opened on SPT's own website: a number for each part and day, nothing about who looked.
    'part_views' => (bool) env('RA_SPT_PART_VIEWS_ENABLED', false),
    'site_url' => 'https://sptmanchester.co.uk',
    'site_applier_url' => 'https://testweb1.sptmanchester.co.uk/spt-apply.php',
    'timeout' => (int) env('RA_SPT_API_TIMEOUT', 8),
    'cache_seconds' => (int) env('RA_SPT_API_CACHE_SECONDS', 60),

    // Page key => API path override (relative to base_url). Unset means SPT's documented path.
    'endpoints' => [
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
