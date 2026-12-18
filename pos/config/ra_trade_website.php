<?php

/*
 * Trade website (16 Dec 2026). Everything is off by default: while off, the storefront carries
 * none of the keys below and behaves exactly as it does today (Repair / Buy / Sell / Accessories,
 * retail prices only). See docs/specs/trade-website-gaps-20261216.md for the full batch.
 */
return [
    // Publish websiteSections in the storefront payload so a shop can hide a storefront section.
    'enabled' => (bool) env('RA_TRADE_WEBSITE_ENABLED', false),
    // Later batches in the same spec (not built yet; listed so the flag names are settled):
    //   parts catalogue on the storefront, trade accounts, trade prices, trade checkout.
    'parts_section_enabled' => (bool) env('RA_TRADE_PARTS_SECTION_ENABLED', false),
    // Batch 2: trade account applications from website accounts, trade prices (ex VAT, from the POS price
    // list, quantity breaks, minimum order) and pay-on-account trade orders into the POS.
    'accounts_enabled' => (bool) env('RA_TRADE_ACCOUNTS_ENABLED', false),
    // 18 Dec: order by pasted list, order history with invoices, and bulk repair booking for approved accounts.
    'bulk_enabled' => (bool) env('RA_TRADE_WEBSITE_BULK_ENABLED', false),
    'bulk_repairs_max' => 50,
];
