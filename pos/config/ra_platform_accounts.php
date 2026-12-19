<?php

// Super Admin > Accounts and resell (19 Dec call). RA_PLATFORM_ACCOUNTS shows the Super Admin page where Taswar
// enters the keys for Repair Access's own accounts (stored encrypted, never shown again). RA_RESELL lets shops
// switch on services that run through those accounts; it stays off, and no charge is taken for usage
// until billing for resold services is approved.
return [
    'enabled' => (bool) env('RA_PLATFORM_ACCOUNTS', false),
    'resell_enabled' => (bool) env('RA_RESELL', false),
    'warn_at_percent' => 80,
];
