<?php

/*
 * Marketplace connectors (Shopify, eBay, Amazon). On discussion hold: every switch is off and nothing connects,
 * lists, publishes or syncs until the owner approves it for that marketplace. Back Market keeps its existing behaviour.
 * Developer keys are Repair Access's own and go only in the server .env, never in the repo, chat or logs.
 */
return [
    'shopify' => [
        'enabled' => (bool) env('RA_MARKETPLACE_SHOPIFY', false),
        'api_version' => env('SHOPIFY_API_VERSION', '2025-01'),
    ],
    'ebay' => [
        'enabled' => (bool) env('RA_MARKETPLACE_EBAY', false),
        'sandbox' => (bool) env('EBAY_SANDBOX', true),
        'client_id' => env('EBAY_CLIENT_ID'),
        'client_secret' => env('EBAY_CLIENT_SECRET'),
        'runame' => env('EBAY_RUNAME'),
    ],
    'amazon' => [
        'enabled' => (bool) env('RA_MARKETPLACE_AMAZON', false),
        'app_id' => env('AMAZON_SPAPI_APP_ID'),
        'lwa_client_id' => env('AMAZON_LWA_CLIENT_ID'),
        'lwa_client_secret' => env('AMAZON_LWA_CLIENT_SECRET'),
        // Draft apps must authorise with version=beta until Amazon publishes the app.
        'draft_app' => (bool) env('AMAZON_SPAPI_DRAFT', true),
        'endpoint' => env('AMAZON_SPAPI_ENDPOINT', 'https://sellingpartnerapi-eu.amazon.com'),
        'marketplace_id' => env('AMAZON_MARKETPLACE_ID', 'A1F83G8C2ARO7P'), // amazon.co.uk
        'seller_central' => env('AMAZON_SELLER_CENTRAL', 'https://sellercentral.amazon.co.uk'),
    ],
];
