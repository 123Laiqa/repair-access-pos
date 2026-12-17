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
        // Existing cPanel accounts in our WHM reseller account (17 Dec 2026): ownership check, pos. and testweb. setup.
        'whm' => App\Services\Hosting\WhmHostingDriver::class,
    ],
    // WHM reseller API. Values live in the server .env only, never in Git or Drive.
    'whm' => [
        'host' => env('RA_WHM_HOST'),
        'port' => (int) env('RA_WHM_PORT', 2087),
        'user' => env('RA_WHM_USER'),
        'token' => env('RA_WHM_TOKEN'),
        'home_base' => env('RA_WHM_HOME_BASE', '/home'),
        'timeout' => (int) env('RA_WHM_TIMEOUT', 30),
    ],
    'testweb_prefix' => 'testweb',
    // Folders inside the shop's cPanel home that this application owns. The main site's folder is never written during setup.
    // Public suffixes with two labels: a root domain under these has three labels (shop.co.uk). Anything else has two (shop.com).
    'two_level_suffixes' => ['co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'net.uk', 'sch.uk', 'ac.uk', 'gov.uk', 'nhs.uk', 'police.uk',
        'com.au', 'net.au', 'org.au', 'co.nz', 'org.nz', 'com.pk', 'net.pk', 'org.pk', 'co.in', 'com.ph', 'co.za', 'com.sg', 'com.my', 'co.ke'],
    'sites_dir' => env('RA_HOSTING_SITES_DIR', ''),
    'backups_dir' => 'ra-backups',
    // cPanel accounts that belong to us, not to a shop: never set up automatically for a shop.
    'own_cpanel_users' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_HOSTING_OWN_CPANEL_USERS', ''))))),
    // "Go live to main domain": replaces the website on the shop's main domain after a backup. Separate switch, off.
    // Pilot: when set (comma separated), only these domains are set up automatically; other signups keep the central POS.
    'pilot_domains' => array_values(array_filter(array_map(fn ($d) => strtolower(trim($d)), explode(',', (string) env('RA_HOSTING_PILOT_DOMAINS', ''))))),
    'publish_enabled' => env('RA_HOSTING_PUBLISH_ENABLED', false),
    // DNS TXT record a shop can add to prove the domain is theirs: _repair-access.<domain> = ra-verify=<token>.
    'txt_label' => '_repair-access',
    'pos_prefix' => 'pos',
    // Our own domains: never accepted as a shop's domain.
    'own_domains' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_HOSTING_OWN_DOMAINS', 'phonelabsburnley.co.uk'))))),
];
