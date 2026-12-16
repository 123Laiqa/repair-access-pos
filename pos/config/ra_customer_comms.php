<?php

// Customer links, SMS, pay-by-link and customer erasure (competitor gaps batch 1, 15 Dec 2026).
// Every switch is off by default. No release or settings save switches them on.
return [
    // Repair tracking page and quote approval link (no customer sign-in).
    'links_enabled' => (bool) env('RA_CUSTOMER_LINKS_ENABLED', false),
    'link_days' => (int) env('RA_CUSTOMER_LINK_DAYS', 90),
    'quote_link_days' => (int) env('RA_QUOTE_LINK_DAYS', 14),

    // SMS repair updates. Provider "fake" never sends: it records the message only.
    'sms_enabled' => (bool) env('RA_SMS_ENABLED', false),
    'sms_provider' => env('RA_SMS_PROVIDER', 'fake'),
    'sms_from' => env('RA_SMS_FROM', 'RepairAccess'),
    'twilio' => [
        'account_sid' => env('RA_TWILIO_ACCOUNT_SID'),
        'auth_token' => env('RA_TWILIO_AUTH_TOKEN'),
        'messaging_service_sid' => env('RA_TWILIO_MESSAGING_SERVICE_SID'),
    ],

    // Pay-by-link for repair deposits and balances. Gateway "fake" never charges.
    'pay_links_enabled' => (bool) env('RA_REPAIR_PAY_LINKS_ENABLED', false),
    'pay_gateway' => env('RA_REPAIR_PAY_GATEWAY', 'fake'),
    'pay_link_days' => (int) env('RA_REPAIR_PAY_LINK_DAYS', 7),

    // Erase or anonymise a customer on request (UK GDPR right to erasure).
    'erasure_enabled' => (bool) env('RA_CUSTOMER_ERASURE_ENABLED', false),
];
