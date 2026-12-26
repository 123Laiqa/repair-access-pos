<?php

// Eva's social media screens (approved 26 Dec 2026): Week plan, Post ideas, Shops you watch and Buyer messages in the shop's Marketing menu.
return [
    // "24", "3,24" or "all"; 0 is off. A shop also needs the marketing screens (RA_MARKETING_SCREENS_SHOPS).
    'shops' => env('RA_SOCIAL_SCREENS_SHOPS', '0'),
    // Super Admin > Research > Shops to watch. No shop sees this page.
    'watch_admin' => (bool) env('RA_SHOPS_TO_WATCH', false),
    // One Instagram reading a week serves every shop. Figures older than this many days are wiped, not shown.
    'read_every_days' => 7,
    'keep_days' => 30,
    // A shop's own additions, and the shared list.
    'most_own' => 30,
    'most_shared' => 200,
];
