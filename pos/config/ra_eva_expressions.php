<?php

// Eva's small human sounds in voice calls (owner, 30 Dec 2026). On for every shop once released.
return [
    // Shop numbers that hear them, separated by commas, or "all". Blank switches them off; anything else also adds them to the owner's training calls.
    'shops' => (string) env('RA_EVA_EXPRESSIONS_SHOPS', 'all'),
];
