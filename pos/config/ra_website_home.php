<?php

/*
 * POS-controlled storefront landing pages and repair booking options (PhoneLabs v4 handoff, 10 Dec 2026).
 * Everything is off by default: while off, /shop-catalogue.php carries none of the new keys and the
 * storefront stays exactly as it is (Store-only repairs).
 */
return [
    // Publish websiteHome (slides, sections, order) and websitePayments in the shop catalogue.
    'enabled' => (bool) env('RA_WEBSITE_HOME_ENABLED', false),
    // Publish websiteFulfilment.repair and accept postal / collect & return / at-home repair requests.
    'repair_modes_enabled' => (bool) env('RA_WEBSITE_REPAIR_MODES_ENABLED', false),
    // Online payment for repair requests (and so Klarna for repairs). Not built: needs product-owner approval.
    'repair_online_payment' => false,
    // Staging-only preview of a storefront package at /storefront-preview/{token}/ for one shop.
    'preview_enabled' => (bool) env('RA_STOREFRONT_PREVIEW_ENABLED', false),
    // Folder holding the storefront package files (index.html, retail-account.js, assets/). Kept on the server,
    // outside the repository, because a package carries a real shop's branding and contact details.
    'preview_package_path' => env('RA_STOREFRONT_PREVIEW_PACKAGE_PATH', storage_path('app/storefront-packages/phonelabs-v4')),
    'max_slides' => 6,
];
