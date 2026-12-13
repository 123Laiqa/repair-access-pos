<?php

// POS Settings → Appearance: shop default and personal colours and font for the staff POS.
// Off by default. Never changes the customer website theme.
return [
    'enabled' => (bool) env('RA_APPEARANCE_ENABLED', false),
    // Optional pilot list of shop ids, comma separated (e.g. "3"). Empty means every shop once enabled.
    'shops' => array_values(array_filter(array_map('intval', explode(',', (string) env('RA_APPEARANCE_SHOPS', ''))))),
];
