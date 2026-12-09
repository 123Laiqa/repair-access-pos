<?php

return [
    'enabled' => env('RA_PORTAL_SEPARATION', false),
    'staff_host' => env('RA_STAFF_HOST', ''),
    'operator_host' => env('RA_OPERATOR_HOST', ''),
    // Keep active API, callback and signed-file origins during a portal move.
    'service_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_SERVICE_HOSTS', ''))))),
];
