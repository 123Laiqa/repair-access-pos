<?php

// Competitor gaps batch 4 (15 Dec 2026): promo codes, discount limits per role and discount reasons at the till.
// Off by default. Turn on only on staging until the owner approves it for live shops.
return [
    'enabled' => (bool) env('RA_TILL_DISCOUNTS', false),
    // Batch 6: automatic multibuy offers (buy X get Y free, X for £N). Off by default.
    'multibuy_enabled' => (bool) env('RA_MULTIBUY', false),
    // Highest manual discount each role may give until the owner changes it. Owners can always give up to 100%.
    'default_limits' => ['manager' => 15, 'cashier' => 5],
];
