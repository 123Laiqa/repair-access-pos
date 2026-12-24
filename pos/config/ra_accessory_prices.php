<?php

/*
 * Accessory price sheet (24 Dec 2026): the shop's accessories with parts sellers' prices beside its own.
 * Shops are named here: "3,24", or "all". 0 leaves it off everywhere. No market prices are loaded.
 */
return [
    'shops' => env('RA_ACCESSORY_PRICE_SHEET_SHOPS', '0'),
    'per_page' => 60,
    // Rows every shop starts with, without prices. Anything else the shop already sells is listed beside them.
    'rows' => [
        'Chargers' => [
            'Plug charger' => ['20W USB-C', '30W USB-C', '45W USB-C', '65W USB-C'],
            'Car charger' => ['20W USB-C', '30W USB-C', '45W USB-C'],
            'Wireless charger' => ['15W pad', '15W stand', '3 in 1'],
            'Power bank' => ['5,000 mAh', '10,000 mAh', '20,000 mAh'],
        ],
        'Cables' => [
            'USB-C to USB-C cable' => ['1m', '2m'],
            'USB-C to Lightning cable' => ['1m', '2m'],
            'USB-A to USB-C cable' => ['1m', '2m'],
            'USB-A to Lightning cable' => ['1m', '2m'],
        ],
        'Cases' => [
            'Clear case' => ['Any model'],
            'Silicone case' => ['Any model'],
            'Tough case' => ['Any model'],
            'Wallet case' => ['Any model'],
        ],
        'Screen protectors' => [
            'Tempered glass' => ['Any model'],
            'Privacy glass' => ['Any model'],
            'Camera glass' => ['Any model'],
        ],
        'Earphones' => [
            'Wired earphones' => ['USB-C', 'Lightning', '3.5mm'],
            'Wireless earbuds' => ['Any model'],
            'Headphones' => ['Wired', 'Wireless'],
        ],
        'Speakers' => [
            'Bluetooth speaker' => ['5W', '10W', '20W'],
        ],
        'More' => [],
    ],
];
