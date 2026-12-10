<?php

// DEL-2 B: website newsletter sign-ups and shop marketing emails. Both switches are off by default.
return [
    // Website footer sign-up (stores consented addresses for the shop).
    'enabled' => (bool) env('RA_NEWSLETTER_ENABLED', false),
    // Shop admins sending marketing emails to subscribed addresses from the POS.
    'send_enabled' => (bool) env('RA_NEWSLETTER_SEND_ENABLED', false),
    'consent_text' => 'Yes, send me news and offers from this shop by email. I can unsubscribe at any time.',
    'max_recipients_per_run' => 500,
];
