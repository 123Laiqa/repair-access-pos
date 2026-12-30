<?php

// Eva's small human sounds in voice calls (owner, 30 Dec 2026). Off until the owner has heard them on a real call and said yes.
return [
    // Shop numbers that hear them, separated by commas, or "all". Blank means nobody; anything else also adds them to the owner's training calls.
    'shops' => (string) env('RA_EVA_EXPRESSIONS_SHOPS', ''),
];
