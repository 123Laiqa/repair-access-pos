<?php

// Competitor gaps batch 11 (15 Dec 2026): WhatsApp repair updates through Meta's WhatsApp Cloud API. Off by default.
// Uses the same opt-in, outbox and credits as text messages (batch 1). Provider "fake" never sends.
return [
    'enabled' => (bool) env('RA_WHATSAPP', false),
    'provider' => env('RA_WHATSAPP_PROVIDER', 'fake'), // fake | meta
    'credits_per_message' => 1,
    // One-go list 4 (19 Dec): each shop connects its own WhatsApp number through Repair Access's Meta Tech Provider app
    // (embedded sign-up), replies land in the POS inbox, and use counts against the shop's monthly WhatsApp limit.
    // Who Meta charges for a shop's own number. 'shop': the shop's own card in its Meta account, which is how a Tech Provider app works.
    // 'resold': Repair Access pays and counts it against the shop's monthly limit; that needs a Meta Solution Partner credit line.
    'own_number_paid_by' => env('RA_WHATSAPP_OWN_PAID_BY', 'shop'),
    'free_replies' => 1000, // Meta, from 1 Oct 2026: free replies per number each month
    'shop_numbers' => (bool) env('RA_WHATSAPP_SHOP_NUMBERS', false),
    // One-go list 4b (19 Dec call): separate mobile and WhatsApp numbers on customers; promotions sent only after the
    // owner approves each one, to customers who opted in; shops may keep the WhatsApp Business app (Meta coexistence).
    'customer_numbers' => (bool) env('RA_CUSTOMER_NUMBERS', false),
    'promos' => (bool) env('RA_WHATSAPP_PROMOS', false),
    'promo_template' => env('RA_WHATSAPP_PROMO_TEMPLATE', 'shop_offer'), // marketing template: {{1}} shop, {{2}} offer, {{3}} stop link
    'promo_batch' => 50,
    'coexistence' => (bool) env('RA_WHATSAPP_COEXISTENCE', false),
    'meta' => [
        'graph_version' => env('RA_WHATSAPP_GRAPH_VERSION', 'v24.0'),
        'phone_number_id' => env('RA_WHATSAPP_PHONE_NUMBER_ID'),
        'access_token' => env('RA_WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('RA_WHATSAPP_APP_SECRET'),       // checks that status and reply webhooks really come from Meta
        'verify_token' => env('RA_WHATSAPP_VERIFY_TOKEN'),   // used once when the webhook is set up in Meta's dashboard
        'template' => env('RA_WHATSAPP_TEMPLATE', 'repair_status_update'),
        'language' => env('RA_WHATSAPP_TEMPLATE_LANGUAGE', 'en_GB'),
    ],
];
