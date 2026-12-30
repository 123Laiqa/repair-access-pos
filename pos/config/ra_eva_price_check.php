<?php

// Eva's price check (owner, 30 Dec 2026): once a week she looks at a shop's own prices and notes the ones that look far too low or
// too high. She reminds the owner or a manager while they talk to her. She never changes a price, and no AI is asked.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_EVA_PRICE_CHECK_SHOPS', '0'),
    'every_days' => 7,
    'low' => 0.67,  // far too low: under two thirds of the lowest suggested price
    'high' => 1.5,  // far too high: over one and a half times the highest suggested price
    // With no suggested price it is compared with the shop's own prices for similar models, using ra_price_page.odd_times.
    'near' => 4,    // how many of those
    'keep' => 300,  // notes in one shop, the furthest out first
    'say' => 3,     // how many she says at once
    'after' => 3,   // in the chat she brings them up at this message, or sooner when they talk about prices
    'new_days' => 14, // for someone this new, the prices are looked at again on each day they come in
    'shops_a_run' => 25,
];
