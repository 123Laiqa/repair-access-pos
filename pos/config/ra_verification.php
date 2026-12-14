<?php

// Brief 14 Dec (03:39): auto-approve new retail shops once business verification succeeds.
// Off by default. Only the sandbox provider exists: no live verification service is chosen or called.
return [
    'enabled' => (bool) env('RA_SHOP_VERIFICATION_ENABLED', false),
    'provider' => env('RA_SHOP_VERIFICATION_PROVIDER', 'sandbox'),
];
