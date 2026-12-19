<?php

// Competitor gaps batch 11 (15 Dec 2026): WhatsApp repair updates through Meta's WhatsApp Cloud API. Off by default.
// Uses the same opt-in, outbox and credits as text messages (batch 1). Provider "fake" never sends.
return [
    'enabled' => (bool) env('RA_WHATSAPP', false),
    'provider' => env('RA_WHATSAPP_PROVIDER', 'fake'), // fake | meta
    'credits_per_message' => 1,
    // One-go list 4 (19 Dec): each shop connects its own WhatsApp number through Repair Access's Meta Tech Provider app
    // (embedded sign-up), replies land in the POS inbox, and use counts against the shop's monthly WhatsApp limit.
    'shop_numbers' => (bool) env('RA_WHATSAPP_SHOP_NUMBERS', false),
    'meta' => [
        'graph_version' => env('RA_WHATSAPP_GRAPH_VERSION', 'v21.0'),
        'phone_number_id' => env('RA_WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('RA_WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('RA_WHATSAPP_APP_SECRET'),       // checks that status and reply webhooks really come from Meta
        'verify_token' => env('RA_WHATSAPP_VERIFY_TOKEN'),   // used once when the webhook is set up in Meta's dashboard
        'template' => env('RA_WHATSAPP_TEMPLATE', 'repair_status_update'),
        'language' => env('RA_WHATSAPP_TEMPLATE_LANGUAGE', 'en_GB'),
    ],
];
