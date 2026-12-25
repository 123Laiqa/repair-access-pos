<?php

/*
 * When a shop moves to a new website theme: read its own old website, match the prices with the POS, show where they differ and let the
 * shopkeeper choose (owner, 25 Dec 2026). Nothing changes without the shopkeeper's answer. Off until the owner says.
 */
return [
    'shops' => (string) env('RA_SITE_COPY_SHOPS', '0'),
    'max_pages' => 150,     // pages opened on the old website
    'max_items' => 3000,
    'step_seconds' => 8,    // each request reads for this long, then the page asks for the next part
    // A price this many times above or below the shop's usual price for that repair, or the other price, is shown as odd.
    'odd_times' => 2.5,
];
