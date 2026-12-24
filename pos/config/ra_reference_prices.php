<?php

// Dot's 17 Dec brief: shared device catalogue, reference prices (Super Admin / CRM) and the shop's
// Device Buying & Selling workspace. Everything is off unless RA_REFERENCE_PRICES_ENABLED is set, and
// shops also switch on "Device buying & selling prices" in Manage features.
return [
    'enabled' => (bool) env('RA_REFERENCE_PRICES_ENABLED', false),

    // A reference older than this is "stale": it is shown, but never applied, and recurring rules pause.
    'stale_after_hours' => (int) env('RA_REFERENCE_PRICES_STALE_HOURS', 36),

    // Only references in this region and currency are used for shop prices.
    'region' => env('RA_REFERENCE_PRICES_REGION', 'GB'),
    'currency' => env('RA_REFERENCE_PRICES_CURRENCY', 'GBP'),

    // Grades the catalogue uses. Buyback and selling prices are matched on these (case is ignored).
    // The same five as the buy and sell price sheet (config/ra_device_sheet.php).
    'grades' => ['Brand new', 'As new', 'Very good', 'Good', 'Faulty'],
    // What price sources also call them. "Fair" and "Excellent" are left out: sources don't agree on what they mean.
    'grade_aliases' => ['new' => 'Brand new', 'like new' => 'As new'],

    // Which price types may drive which shop prices. Cash buyback, voucher and retail sale prices never mix.
    'sides' => [
        'buy' => ['buyback_cash'],
        'sell' => ['retail_sale'],
    ],

    // Recurring rules never move one price by more than this unless the rule sets its own (lower or higher) limit.
    'default_max_change_bps' => 1000,

    // Platform staff (for example CRM staff) who may enter and review reference rows. Super Admins always may.
    // Comma-separated user ids. Approving a source and its allowed uses stays with Super Admins.
    'editor_user_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('RA_REFERENCE_PRICES_EDITOR_USER_IDS', ''))))),

    // Paperclip / CRM hand-off without a browser session: sha256 of a bearer token. Rows it sends wait for review.
    'agent_token_sha256' => (string) env('RA_REFERENCE_PRICES_AGENT_TOKEN_SHA256', ''),
];
