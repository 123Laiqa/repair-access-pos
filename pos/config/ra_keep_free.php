<?php

// "Keep it free" (owner, 18 Dec 2026): while on, Repair Access charges nothing for any subscription or paid service
// (POS and website subscriptions, signup card step, statements, store products, themes, Growth Centre, marketing,
// mailboxes). Super Admin switches it on or off under Keep it free; that choice wins over this default.
return [
    'default' => (bool) env('RA_KEEP_FREE', false),
];
