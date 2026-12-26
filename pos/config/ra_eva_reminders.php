<?php

// Eva's reminders and alerts (owner, 26 Dec 2026): she keeps the reminders people ask for, says what is still waiting, and the
// POS shows it on the screen. Each person switches alerts and sounds on or off.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_EVA_REMINDERS_SHOPS', '0'),
    'poll_seconds' => 60,
    'max' => 50, // open reminders per person
];
