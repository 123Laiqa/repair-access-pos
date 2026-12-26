<?php

// A person's own Hotmail in the POS, with Eva as the helper (owner, 26 Dec 2026). For now made-up emails only: there is no way to
// connect a real mailbox. Before one is: Microsoft's rules checked, and Eva on a plan that may be given private emails.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_MY_EMAIL_SHOPS', '0'),
];
