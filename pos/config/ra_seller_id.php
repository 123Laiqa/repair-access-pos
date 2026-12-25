<?php

/*
 * Seller ID and photo (25 Dec 2026): when a shop buys a device from a customer, staff can add a picture of the seller's ID and
 * of the seller. Both are optional. Shops are named here: "24", "3,24", or "all". 0 is off.
 */
return [
    'shops' => env('RA_SELLER_ID_SHOPS', '0'),
    'months' => 24,                                   // kept this long unless the owner picks another period
    'periods' => [3 => '3 months', 6 => '6 months', 12 => '1 year', 24 => '2 years', 36 => '3 years', 60 => '5 years', 72 => '6 years'],
    'link_minutes' => 15,                             // how long the phone link from the square code works
    'max_kb' => 12288,
    'max_side' => 1800,
];
