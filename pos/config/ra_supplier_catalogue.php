<?php

// Parts supplier catalogue: supplier price lists, cross-supplier search and draft purchase orders. Off by default.
// Live supplier feeds need each supplier's API access and approval; only the test stand-in ("fake") exists.
return [
    'enabled' => (bool) env('RA_SUPPLIER_CATALOGUE', false),
    'feed' => env('RA_SUPPLIER_FEED', 'none'), // none | fake
    'max_rows' => 20000,
];
