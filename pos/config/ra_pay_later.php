<?php

/*
 * Pay later on repair payment links: Klarna (Hosted Payment Page, order placed and captured by Klarna) and Clearpay
 * (pay in 4). Each shop uses its own merchant account (API username or merchant ID + secret, stored encrypted) and
 * can test on the provider's sandbox first. Money goes straight to the shop's own account. Each is off by default.
 */
return [
    'klarna' => [
        'enabled' => (bool) env('RA_KLARNA', false),
        'api' => 'https://api.klarna.com',
        'sandbox_api' => 'https://api.playground.klarna.com',
    ],
    'clearpay' => [
        'enabled' => (bool) env('RA_CLEARPAY', false),
        'api' => 'https://global-api.clearpay.co.uk',
        'sandbox_api' => 'https://global-api-sandbox.clearpay.co.uk',
        'user_agent' => 'RepairAccessPOS/1.0',
    ],
];
