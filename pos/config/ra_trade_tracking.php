<?php

/*
 * Retail <-> trade tracking (18 Dec 2026). Off by default. While off, nothing on any screen changes.
 * See docs/specs/trade-tracking-20261218.md.
 */
return [
    // Tracking board (buying / selling), order delivery stages, trade job IMEI, courier and tracking
    // number, link to the retail repair ticket, customer update from the trade job, case alerts.
    'enabled' => (bool) env('RA_TRADE_TRACKING_ENABLED', false),
    // Send queued trade emails (trade jobs and trade orders) every five minutes from the scheduler.
    // Trade emails go to the two shops only, never to the end customer. Keep off until email sending
    // is approved for the environment; the manual ra:trade-send-mail command still works either way.
    'mail_auto_send' => (bool) env('RA_TRADE_MAIL_AUTO_SEND', false),
    'mail_batch' => (int) env('RA_TRADE_MAIL_BATCH', 20),
];
