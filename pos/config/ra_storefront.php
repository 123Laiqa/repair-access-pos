<?php

return [
    // Shop and branch used by the customer app API and by storefront hosts without a registered domain.
    'fallback_shop' => (int) env('RA_STOREFRONT_FALLBACK_SHOP', 3),
    'fallback_branch' => (int) env('RA_STOREFRONT_FALLBACK_BRANCH', 4),
    // Hosts that may serve the fallback shop (the original pilot website).
    'fallback_hosts' => array_filter(array_map('trim', explode(',', (string) env('RA_STOREFRONT_FALLBACK_HOSTS', 'testweb.phonelabsburnley.co.uk')))),
];
