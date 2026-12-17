<?php

/**
 * eNom domain registration (17 Dec 2026). Built now, switched off: no domain purchase is offered and no eNom
 * request is sent while RA_ENOM_ENABLED is false. The reseller UID and API token are entered in Super Admin
 * (stored encrypted, never shown again), never in Git or Drive. Real registrations need, in order: the switch
 * on, the live connection verified, a test-mode signup that registered in eNom's test system, RA_ENOM_REAL_REGISTRATIONS
 * on in the server .env, and a separate authorisation by a Super Admin.
 */
return [
    'enabled' => env('RA_ENOM_ENABLED', false),
    'real_registrations' => env('RA_ENOM_REAL_REGISTRATIONS', false),
    'endpoints' => [
        'test' => 'https://resellertest.enom.com/interface.asp',
        'live' => 'https://reseller.enom.com/interface.asp',
    ],
    'years' => 1,
    'timeout' => (int) env('RA_ENOM_TIMEOUT', 30),
];
