<?php

/*
 * The phone trader menu, joined up (owner, 30 Dec 2026). Each line takes shop numbers with commas, "all", or 0 for off, and only ever
 * reaches a shop that has phones by IMEI and the phone trader menu.
 */
return [
    // The price grid asks about phones in stock that have their own price, and the till charges the phone's own price as a bulk sale does.
    'prices' => (string) env('RA_PHONE_GRID_SHOPS', '0'),
    // A line on the stock and price pages that says which place is for phones and which is for other stock.
    'signs' => (string) env('RA_PHONE_SIGNS_SHOPS', '0'),
    // Eva knows this menu: its words, which page is for what, and when to ask first.
    'eva' => (string) env('RA_EVA_PHONE_LAYOUT_SHOPS', '0'),
    // Eva may save stock and prices on this menu. While this is off she opens the page and the person saves.
    'eva_changes' => (string) env('RA_EVA_PHONE_CHANGES_SHOPS', '0'),
    // The menu, list names and column headings use the words and order of the shop's old POS (owner, 31 Dec 2026). See App\Services\Phones\OldWords.
    'match' => (string) env('RA_PHONE_MATCH_SHOPS', '0'),

    // Saves of stock and prices that Eva leaves to the person while eva_changes is off. Only shops on the phone trader menu.
    'eva_waits' => [
        // phones
        '/pos/phones/(unit/[0-9]+|prices|trade-price|levels|grid-prices|add|move|checks|trade-in|costs(/[0-9]+)?|deliveries/[0-9]+(/(cost|margin|state))?|returns/new/[a-z]+|sale/add-phone)',
        // prices
        '/pos/price-grid/(cell|fill|product)', '/pos/prices/[a-z0-9]+/(cell|fill|live|column|undo|words)', '/pos/prices/accessories/(item/[0-9]+|find|start)', '/pos/prices/manage/.*', '/pos/prices/search/[a-z]+(/stop)?',
        '/pos/grids/(repairs|devices|accessories)/(cell|price|fill|buy|conditions)', '/pos/repair-prices', '/pos/pricing/bulk',
        '/pos/price-lists(/(?!quote$).*)?', '/pos/trade-website/price-lists/.*', '/pos/customers/[0-9]+/price-list',
        // products and other stock
        '/pos/products(/.*)?', '/pos/catalog/products(/[0-9]+)?', '/pos/catalog-manager/(buy|sell|accessories)(/.*)?', '/pos/inventory/(adjust|grid|(bulk-add|files|files/new-products)/confirm)',
        '/pos/stock/(add|list/.*)', '/pos/stock-(controls|tools|requests)/(?!columns$|review$).*', '/pos/stock-requests', '/pos/stocktake(/.*)?', '/pos/damaged-stock(/update)?', '/pos/purchase-orders/[0-9]+/receive(/bulk)?',
    ],
];
