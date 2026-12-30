<?php

return [
    // Phone Labs (shop 3) keeps its own two switches.
    'enabled' => env('RA_PHONELABS_EXCHANGE_ENABLED', false),
    'reconcile' => env('RA_PHONELABS_EXCHANGE_RECONCILE', false),
    // Every other shop: the shops whose TEST website has the combined Buy and Sell checkout, for example "19" or "19,20". Off by default.
    'shops' => env('RA_BUY_SELL_SHOPS', '0'),
    // A customer's bank details are deleted when the shop records the payment, and never kept longer than this.
    'bank_details_days' => 30,
];
