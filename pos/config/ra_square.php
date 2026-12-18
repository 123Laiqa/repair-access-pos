<?php

/*
 * Square Terminal (Terminal API checkouts): the POS sends the amount to a paired Square Terminal and settles the sale
 * only once Square's own payment shows it COMPLETED for the right amount in GBP. Each shop uses its own Square access
 * token; nothing is charged to Repair Access. Switched off by default.
 */
return [
    'terminal_enabled' => (bool) env('RA_SQUARE_TERMINAL', false),
    'api' => 'https://connect.squareup.com',
    'sandbox_api' => 'https://connect.squareupsandbox.com',
    'version' => env('SQUARE_API_VERSION', '2025-01-23'),
];
