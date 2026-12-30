<?php

return [
    'enabled' => env('RA_PHONELABS_SELL_KEY_REVIEW', false),
    // No operator or environment switch for restoration in this review-only release.
    'apply' => false,
];
