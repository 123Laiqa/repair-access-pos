<?php

// "Connect with Google" (Taswar, 22 Dec): one page with a button per Google service, and one return address for every
// POS address, so Google Cloud needs a single redirect URI instead of one per shop. Off by default. Each service also
// keeps its own switch: this page only offers services that are switched on.
return [
    'enabled' => (bool) env('RA_GOOGLE_CONNECT', false),
    // Empty = https://{staff host}/pos/google-drive/callback. Must match the redirect URI in Google Cloud exactly.
    'callback_url' => env('RA_GOOGLE_CONNECT_CALLBACK', ''),
    'state_minutes' => 15,
];
