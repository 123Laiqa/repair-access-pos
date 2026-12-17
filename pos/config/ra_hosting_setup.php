<?php

/**
 * Signup auto-setup: when a new trial shop gives a domain that is already in our reseller hosting account,
 * the POS is queued for pos.<domain> and handed to the hosting driver.
 *
 * Off by default. The only built-in driver is "manual": it records each setup with its steps for an operator
 * (Super Admin > Hosting setup) and calls no hosting, DNS or domain API. An automatic driver can be added
 * later by implementing App\Services\Hosting\RaHostingDriver; its credentials live in the server .env only.
 */
return [
    'enabled' => env('RA_HOSTING_AUTOSETUP_ENABLED', false),
    'driver' => env('RA_HOSTING_DRIVER', 'manual'),
    'drivers' => [
        'manual' => App\Services\Hosting\ManualHostingDriver::class,
    ],
    'pos_prefix' => 'pos',
    // Our own domains: never accepted as a shop's domain.
    'own_domains' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_HOSTING_OWN_DOMAINS', 'phonelabsburnley.co.uk'))))),
];
