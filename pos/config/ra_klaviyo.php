<?php

/*
 * Klaviyo list sync for newsletter subscribers (people who ticked the newsletter consent box). Each shop uses its own
 * Klaviyo private API key (stored encrypted). Unsubscribes in either place win; nobody is re-subscribed. Off by default.
 */
return [
    'enabled' => (bool) env('RA_KLAVIYO', false),
    'api' => 'https://a.klaviyo.com/api',
    'revision' => '2024-10-15',
    'batch' => 100,
    'timeout_seconds' => 15,
];
