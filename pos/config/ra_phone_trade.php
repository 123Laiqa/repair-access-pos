<?php

/*
 * Phones by IMEI for shops that trade in bulk (owner, 28 Dec 2026): stock in with cost and supplier, extra costs, bulk sale with a typed
 * price, IMEI history and IMEI labels. Shop numbers with commas, "all", or 0 for off.
 */
return [
    'shops' => (string) env('RA_PHONE_TRADE_SHOPS', '0'),
    'max_in' => 500,     // phones in one delivery file
    'max_sell' => 500,   // lines on one bulk sale
    'max_costs' => 200,  // phones given an extra cost at once
    'reverse_from_pence' => 500000, // reverse charge on phones applies from £5,000 before VAT on one invoice
];
