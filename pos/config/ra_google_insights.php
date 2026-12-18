<?php

/*
 * Website visitors (Google Analytics 4) and Google searches (Search Console) for the shop's own website,
 * read-only, through the shop's own Google sign-in. Tokens are stored encrypted. Off by default.
 * provider: fake shows clearly-labelled sample figures (for staging); google talks to Google.
 */
return [
    'enabled' => (bool) env('RA_GOOGLE_INSIGHTS', false),
    'provider' => env('RA_GOOGLE_INSIGHTS_PROVIDER', 'fake'),
    'client_id' => env('RA_GOOGLE_INSIGHTS_CLIENT_ID'),
    'client_secret' => env('RA_GOOGLE_INSIGHTS_CLIENT_SECRET'),
    'cache_minutes' => 15,
];
