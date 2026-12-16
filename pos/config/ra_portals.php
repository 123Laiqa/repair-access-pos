<?php

return [
    'enabled' => env('RA_PORTAL_SEPARATION', false),
    'staff_host' => env('RA_STAFF_HOST', ''),
    'operator_host' => env('RA_OPERATOR_HOST', ''),
    // Keep active API, callback and signed-file origins during a portal move.
    // Lets the free-trial signup (/start-trial, /welcome) run on the staff portal address, where the
    // Repair Access sales site sends new customers. Off by default; only on the configured staff host itself.
    'trial_on_staff_host' => env('RA_TRIAL_ON_STAFF_HOST', false),
    // The static sales site's address (https://<main domain>). With the split on, the trial pages link their
    // Features, Pricing and Demo links there, because the staff address does not serve those pages.
    'sales_site_url' => env('RA_SALES_SITE_URL', ''),
    'service_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_SERVICE_HOSTS', ''))))),
];
