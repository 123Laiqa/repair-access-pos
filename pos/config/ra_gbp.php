<?php

// SEO part B: Google Business Profile API connection. Off by default. Needs Google's API access approval and an
// OAuth client before it can be switched on. With the switch off, no route talks to Google and the screens show
// the "copy by hand" text from part A.
return [
    'api_enabled' => (bool) env('RA_GBP_API_ENABLED', false),
    'client_id' => env('RA_GBP_CLIENT_ID', ''),
    'client_secret' => env('RA_GBP_CLIENT_SECRET', ''),
    // Must match the redirect URI registered on the OAuth client. Defaults to this app's callback route.
    'redirect_uri' => env('RA_GBP_REDIRECT_URI', ''),
    'scope' => 'https://www.googleapis.com/auth/business.manage',
    'timeout' => 15,
    // Most changes and posts sent in one press of "Send to Google".
    'max_per_send' => 25,
];
