<?php

return [
    'concepts' => env('RA_APP_BUILDER_CONCEPTS', false),
    'enabled' => env('RA_APP_BUILDER_ENABLED', false),
    'shop' => env('RA_APP_BUILDER_SHOP'),
    'branch' => env('RA_APP_BUILDER_BRANCH'),
    'reviewer' => env('RA_APP_BUILDER_MANAGER'),
    'verified_domain' => env('RA_APP_BUILDER_VERIFIED_DOMAIN'),
    'staff_host' => env('RA_APP_BUILDER_STAFF_HOST'),
    'binding' => env('RA_APP_BUILDER_TLS_BINDING'),
    'retail' => env('RA_APP_BUILDER_RETAIL', false),
    'trade' => env('RA_APP_BUILDER_TRADE', false),
];
