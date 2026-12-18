<?php

/*
 * Stripe Terminal card readers (server-driven: the POS sends the payment to a smart reader such as the
 * BBPOS WisePOS E or Stripe Reader S700). Each shop connects its own Stripe account with its own secret or
 * restricted key; nothing is charged to Repair Access. Switched off by default.
 */
return [
    'enabled' => (bool) env('RA_STRIPE_TERMINAL', false),
    'api' => 'https://api.stripe.com',
];
