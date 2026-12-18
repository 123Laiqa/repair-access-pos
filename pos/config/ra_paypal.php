<?php

/*
 * PayPal for repair pay-by-link (Orders v2): the customer can choose PayPal instead of card. Each shop uses its own
 * PayPal REST app (client ID + secret, stored encrypted); money goes to the shop's own PayPal account. Off by default.
 */
return [
    'enabled' => (bool) env('RA_PAYPAL', false),
    'api' => 'https://api-m.paypal.com',
    'sandbox_api' => 'https://api-m.sandbox.paypal.com',
];
