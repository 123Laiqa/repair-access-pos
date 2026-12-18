<?php

/*
 * Accessories theme (18 Dec 2026, docs/specs/accessories-theme-20261218.md). Off by default.
 * While off: the "Accessories" design is not listed in the Theme Store or gallery, no pricing-mode setting is read,
 * the storefront catalogue and profile carry none of the new keys, website promo codes are refused, and the
 * POS settings screen 404s. Nothing about the current storefront changes.
 */
return [
    'enabled' => (bool) env('RA_ACCESSORIES_THEME_ENABLED', false),
    // Product channels whose prices are hidden from visitors in "trade_only" mode. Repairs and trade-in offers keep theirs.
    'gated_channels' => ['buy', 'accessories', 'parts'],
];
