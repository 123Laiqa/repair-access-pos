<?php

/*
 * Parcel2Go courier price comparison. Each shop uses its own Parcel2Go API client (ID + secret, stored encrypted) and
 * can use Parcel2Go's sandbox first. Quotes only: booking a label spends money, so it is not offered here. Off by default.
 */
return [
    'enabled' => (bool) env('RA_PARCEL2GO', false),
    'api' => 'https://www.parcel2go.com',
    'sandbox_api' => 'https://sandbox.parcel2go.com',
    'scope' => 'public-api',
    'timeout_seconds' => 20,
];
