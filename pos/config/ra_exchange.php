<?php

return [
    'enabled' => env('RA_PHONELABS_EXCHANGE_ENABLED', false),
    'fiveg_review' => env('RA_5G_EXCHANGE_REVIEW', false), // Estimates only, no financial or fulfilment actions.
    'reconcile' => env('RA_PHONELABS_EXCHANGE_RECONCILE', false),
];
