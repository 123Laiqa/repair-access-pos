<?php

return [
    'enabled' => env('RA_SALES_INTAKE_ENABLED', false),
    // Exact central HTTPS host: never a shop's storefront or a tenant's POS.
    'host' => env('RA_SALES_INTAKE_HOST', ''),
    // Explicit UTC cutover. No historical signup import by accident.
    'signup_since' => env('RA_SALES_INTAKE_SIGNUP_SINCE', ''),
];
