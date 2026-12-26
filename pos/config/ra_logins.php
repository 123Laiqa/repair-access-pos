<?php

// Logins (owner, 26 Dec 2026): the shop owner keeps website sign-ins here. Passwords are locked and opened in the
// browser with the person's fingerprint, face or screen lock; the server only ever holds them locked.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_LOGINS_SHOPS', '0'),
    'max' => 500,
    'devices' => 8,
];
