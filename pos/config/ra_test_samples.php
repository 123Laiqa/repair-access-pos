<?php

// Sample stock on the shops' TEST websites (testweb. addresses), so Buy, Sell and Accessories can be tried before a shop's own
// stock is in (owner, 31 Dec 2026). Shops are named here: "43", "26,43" or "all". Blank or "0" means nobody.
// The samples live in App\Services\RaTestSamples, never in a shop's stock or price tables.
return [
    'shops' => (string) env('RA_TEST_SAMPLE_STOCK_SHOPS', ''),
    'keep_days' => 30, // sample orders hold a tester's name, email and phone number, so they are deleted after this
];
