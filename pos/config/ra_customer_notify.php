<?php

// Per-customer choice of how repair updates reach them (email, SMS, WhatsApp). Off by default: with it off, or for a
// customer with no saved choice, every channel the shop already uses keeps working exactly as before.
return [
    'enabled' => (bool) env('RA_CUSTOMER_NOTIFY_PREFS', false),
];
