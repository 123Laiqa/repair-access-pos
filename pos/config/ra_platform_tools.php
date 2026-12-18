<?php

// Competitor gaps batch 5 (15 Dec 2026): merge duplicate customers, outbound webhooks,
// owner-issued API keys and scheduled email reports. Everything is off until the owner of
// Repair Access switches it on for staging. Nothing here needs a third-party account.
return [
    'merge_enabled' => (bool) env('RA_CUSTOMER_MERGE', false),
    'webhooks_enabled' => (bool) env('RA_WEBHOOKS', false),
    'api_keys_enabled' => (bool) env('RA_SHOP_API_KEYS', false),
    'email_reports_enabled' => (bool) env('RA_EMAIL_REPORTS', false),
    // Batch 13: Zapier app. Needs webhooks and API keys on as well.
    'zapier_enabled' => (bool) env('RA_ZAPIER', false),
    'zapier_hook_hosts' => ['hooks.zapier.com'],
    'zapier_max_hooks' => 50,

    // Webhooks: minutes to wait before each retry, then the delivery is marked failed.
    'webhook_backoff_minutes' => [1, 5, 30, 120, 360],
    'webhook_timeout_seconds' => 10,
    // An endpoint is switched off after this many failed attempts in a row.
    'webhook_disable_after' => 50,
    'webhook_batch' => 200,

    // Email reports go out after this hour, shop time (Europe/London).
    'report_hour' => 7,
    // 18 Dec: "All integrations" list on the Integrations page (status of every agreed integration). Opens the page for owners.
    'integrations_directory' => (bool) env('RA_INTEGRATIONS_DIRECTORY', false),
    // 18 Dec build list item 9: Manage Features as a catalogue: status and group filters, on/off switches,
    // Settings links on each card, and an Integrations section (eBay and other marketplaces shown On hold).
    'features_catalogue' => (bool) env('RA_FEATURES_CATALOGUE', false),
];
