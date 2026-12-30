<?php

// One independently approved live account and public-key fingerprint per candidate.
$reviewed = [];
foreach (array_unique(array_column(\App\Services\RaQuickModels::VERIFIED, 0)) as $shop) {
    if ($shop === 3) continue;
    $value = env('RA_TESTWEB_ELEMENTS_'.$shop, '');
    if ($value === '' || $value === 'off') continue;
    $parts = is_string($value) ? explode(':', $value) : [];
    $reviewed[$shop] = count($parts) === 3 ? ['account'=>$parts[0], 'pk_sha256'=>$parts[1], 'business_sha256'=>$parts[2]] : [];
}
$rejectedTop = env('RA_TOP_MOBILE_REJECTED_MERCHANT','');
$rejectedParts = is_string($rejectedTop) ? explode(':',$rejectedTop) : [];
return [
    'reviewed_merchants' => $reviewed,
    // Protected SHA256 triplet: old provider account, public key, business name.
    // Empty/malformed keeps ALL Top Mobile website merchant approval unavailable.
    'top_mobile_rejected_merchant' => count($rejectedParts)===3
        ? ['account_sha256'=>$rejectedParts[0],'pk_sha256'=>$rejectedParts[1],'business_sha256'=>$rejectedParts[2]] : [],
    // Explicit shop-id allowlist. Never enable every shop implicitly.
    'local_enabled' => (bool) env('RA_POSTCODE_LOCAL_ENABLED', false),
    'local_shops' => (string) env('RA_POSTCODE_LOCAL_SHOPS', ''),
    'dataset_epoch' => (string) env('RA_POSTCODE_DATASET_EPOCH', '2026-12-28'),
    // Optional server-to-provider token; never expose in storefront JS, settings views or logs.
    'server_token' => (string) env('RA_POSTCODE_LOCAL_SERVER_TOKEN', ''),
    // The selected host requires online collection payment. Default off means the provider is not available, never free collection.
    'collection_windows_enabled' => (bool) env('RA_COLLECTION_WINDOWS_ENABLED', false),
    'repair_website_payment_enabled' => (bool) env('RA_REPAIR_WEBSITE_PAYMENT_ENABLED',false),
    'collection_payment_enabled' => (bool) env('RA_COLLECTION_PAYMENT_ENABLED', false),
    'collection_payment_shop' => (int) env('RA_COLLECTION_PAYMENT_SHOP', 3),
    'collection_payment_host' => (string) env('RA_COLLECTION_PAYMENT_HOST', 'testweb.phonelabs.co.uk'),
    // Optional exact host=shop-id pairs. Empty by default: no new shop is enrolled.
    'collection_rollout_pairs' => (string) env('RA_COLLECTION_ROLLOUT_PAIRS', ''),
    // Empty disables new live Elements sessions. Only the verified PhoneLabs account ID, never a key.
    'phonelabs_live_elements_account' => (string) env('RA_PHONELABS_LIVE_ELEMENTS_ACCOUNT', ''),
    // Separate sandbox-only flags.
    'inline_elements_enabled' => (bool) env('RA_COLLECTION_ELEMENTS_ENABLED', false),
    'inline_elements_pairs' => (string) env('RA_COLLECTION_ELEMENTS_PAIRS', ''),
];
