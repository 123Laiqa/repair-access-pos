<?php

// Trade POS invited shops. Off by default; staging switches it on with RA_TRADE_INVITES_ENABLED=true.
return [
    'enabled' => (bool) env('RA_TRADE_INVITES_ENABLED', false),
    // Off: the setup link is shown to the trader to pass on, and no email is sent.
    // On: the owner is emailed the link. Keep off until email sending is approved for the environment.
    'send_email' => (bool) env('RA_TRADE_INVITES_SEND_EMAIL', false),
    'mailer' => env('RA_TRADE_INVITES_MAILER'),
    'link_days' => (int) env('RA_TRADE_INVITES_LINK_DAYS', 7),
    // Batch 2: invited shops send order requests to their inviting trader. Needs 'enabled' too.
    'buying' => (bool) env('RA_TRADE_BUYING_ENABLED', false),
    // New-product / price-change alerts from traders to their linked shops. Records alerts in POS only;
    // the mobile channel is recorded as sandbox and never pushed from here. Needs 'enabled' too.
    'notify' => (bool) env('RA_TRADE_NOTIFY_ENABLED', false),
];
