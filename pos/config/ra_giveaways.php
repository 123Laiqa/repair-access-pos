<?php

return [
    // Giveaways under Discounts and promo codes (17 Dec brief, item 10). Off until the owner asks for it.
    'enabled' => (bool) env('RA_GIVEAWAYS', false),
    'max_winners' => 50,
];
