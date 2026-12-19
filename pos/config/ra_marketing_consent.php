<?php

// One-go list 4b (19 Dec call): marketing opt-in at the till and repair booking. Off by default.
// The tick box is always unticked; ticking it records agreement for WhatsApp, text and email marketing,
// each only for a contact the customer has given. Service messages (repair updates, receipts, reminders)
// never depend on it. Every marketing message carries a stop link that records the withdrawal.
return [
    'counter_optin' => (bool) env('RA_MARKETING_OPTIN', false),
    'wording' => env('RA_MARKETING_OPTIN_WORDING', 'Send me offers, giveaways and news from this shop by WhatsApp, text and email. I can stop at any time.'),
];
