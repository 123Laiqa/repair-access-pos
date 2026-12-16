<?php

/*
 * Dojo (formerly Paymentsense) card terminals, through Dojo's Pay at Counter cloud API.
 * Switched off by default. RA_DOJO_SIMULATE uses a built-in simulator instead of Dojo, for staging.
 * The software house and reseller IDs are issued to Repair Access by Dojo; the sandbox values are Dojo's public test ones.
 */
return [
    'enabled' => (bool) env('RA_DOJO', false),
    'simulate' => (bool) env('RA_DOJO_SIMULATE', false),
    'api' => 'https://api.dojo.tech',
    'version' => env('DOJO_API_VERSION', '2026-02-27'),
    'software_house_id' => env('DOJO_SOFTWARE_HOUSE_ID'),
    'reseller_id' => env('DOJO_RESELLER_ID'),
    'sandbox_software_house_id' => 'softwareHouse1',
    'sandbox_reseller_id' => 'reseller1',
];
