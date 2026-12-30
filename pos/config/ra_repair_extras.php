<?php

// Screen protector and phone cover on every phone and tablet in the repair booking (owner, 31 Dec 2026). Test websites only.
return [
    // Shop ids ("24"), "all" or "0" (off).
    'shops' => (string) env('RA_REPAIR_EXTRAS_SHOPS', '0'),
    // What a shop charges until its owner saves other prices in the POS, in pence.
    'protector_pence' => 999, 'cover_pence' => 999, 'both_pence' => 1799,
];
