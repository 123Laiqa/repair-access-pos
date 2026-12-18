<?php

/*
 * Aircall caller look-up. When a call comes in, Aircall tells Repair Access (webhook); if the number belongs to one of
 * the shop's customers, an Insight Card with the customer's name and open repairs appears for the agent in Aircall.
 * Each shop uses its own Aircall API ID + token (stored encrypted). Nothing else is sent. Off by default.
 */
return [
    'enabled' => (bool) env('RA_AIRCALL', false),
    'api' => 'https://api.aircall.io/v1',
    'timeout_seconds' => 10,
];
