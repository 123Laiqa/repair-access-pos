<?php

// Sell on Facebook (owner, 26 Dec 2026): Eva writes a Marketplace listing for a phone in stock and the person posts it on Facebook themselves.
// The same phone goes on the shop's Page, a pretend one inside the POS for now. Nothing here signs in to, reads or posts to Facebook.
return [
    // Shop ids, 'all' or '0' (off). A shop also needs the social screens (RA_SOCIAL_SCREENS_SHOPS).
    'shops' => (string) env('RA_FACEBOOK_SELL_SHOPS', '0'),
    'most_photos' => 10,
];
