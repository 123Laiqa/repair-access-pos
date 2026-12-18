<?php

/*
 * Mailchimp audience sync for newsletter subscribers (people who ticked the newsletter consent box). Each shop uses its
 * own Mailchimp API key, stored encrypted. Nobody is re-subscribed: unsubscribes in either place win. Off by default.
 */
return [
    'enabled' => (bool) env('RA_MAILCHIMP', false),
    'batch' => 200,
    'timeout_seconds' => 15,
];
