<?php

/*
 * Repair price sheet (24 Dec 2026): every model and repair in one sheet, with market prices, parts sellers' prices and the shop's own.
 * Shops are named here: "3,24", or "all". 0 leaves every shop on the earlier price grid.
 */
return [
    'shops' => env('RA_REPAIR_PRICE_SHEET_SHOPS', '0'),
    'models_per_page' => 25,
    // The order shops asked for. Every other brand follows by name.
    'brands' => ['iPhone', 'Samsung', 'Google', 'Huawei', 'OnePlus', 'Honor', 'Sony', 'Lenovo'],
];
