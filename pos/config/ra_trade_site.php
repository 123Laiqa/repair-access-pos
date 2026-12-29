<?php

/*
 * A shop's own trade website at /trade on its website address (owner, 29 Dec 2026): phones live from the POS, prices only for shops it has
 * approved. Which website shows which shop's phones is a row in ra_trade_sites, set by Repair Access.
 */
return [
    'enabled' => (bool) env('RA_TRADE_SITE', false),
    'emails' => (bool) env('RA_TRADE_SITE_EMAILS', false), // "approved" and order emails, live address only
    'hold_minutes' => 15,
    'owner_hours' => 12,
    'link_hours' => 48, // a new password link
];
