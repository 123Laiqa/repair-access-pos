<?php

// Tells our own office CRM who has a login at each shop and their access level, so support knows who it is helping (owner, 31 Dec 2026).
// Needs the CRM connection in config/services.php and CRM_POS_LOGINS on in the CRM. Switch on only after the words in config/ra_legal.php are live.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_CRM_LOGINS_SHOPS', '0'),
    // Shops sent in one run, every five minutes. A shop is sent when something changed, and once a day in any case.
    'each_run' => 40,
];
