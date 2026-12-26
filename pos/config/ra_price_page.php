<?php

/*
 * One price page (26 Dec 2026): Repairs, Buy, Sell and Accessories, with prices that wait for "Go live".
 * Buy = the customer buys from the shop. Sell = the customer sells to the shop.
 * Shops are named here: "24", or "all". 0 leaves every shop on the earlier price sheets.
 */
return [
    'shops' => env('RA_PRICE_PAGE_SHOPS', '0'),
    'per_page' => ['repairs' => 25, 'buy' => 12, 'sell' => 12, 'accessories' => 25],

    /*
     * The columns a shop starts with. A shop may rename, add and remove them. 'from' is the name the same prices had on the
     * 24 December sheet, and the name suggested prices still come under.
     */
    'columns' => [
        'buy' => [
            ['name' => 'A', 'from' => 'as_new', 'words' => 'Hardly used, with no marks. Everything works.'],
            ['name' => 'B', 'from' => 'very_good', 'words' => 'Light marks that are hard to see. Everything works.'],
            ['name' => 'C', 'from' => 'good', 'words' => 'Scratches or small dents you can see, no cracks. Everything works.'],
        ],
        'sell' => [
            ['name' => 'Excellent', 'from' => 'as_new', 'words' => 'Hardly used, with no marks. Everything works.'],
            ['name' => 'Good', 'from' => 'very_good', 'words' => 'Light marks that are hard to see. Everything works.'],
            ['name' => 'Fair', 'from' => 'good', 'words' => 'Scratches or small dents you can see, no cracks. Everything works.'],
            ['name' => 'Faulty', 'from' => 'faulty', 'words' => 'Cracked, damaged or not working properly.'],
        ],
    ],

    // Phone brands offered to every shop in Manage brands, even before the Super Admin catalogue has them.
    'brands' => ['Apple', 'Samsung', 'Google', 'Huawei', 'OnePlus', 'Honor', 'Sony', 'Motorola', 'Oppo', 'Xiaomi Redmi', 'TCL', 'Infinix', 'Nokia'],

    // The accessory categories a shop can start with: name, what it goes with, subcategories. Every shop may change them.
    'accessories' => [
        ['Cases and covers', 'model', ['Clear case', 'Silicone case', 'Tough case', 'Wallet case', 'Magnetic case']],
        ['Screen protectors', 'model', ['Tempered glass', 'Privacy glass', 'Camera glass']],
        ['Chargers', 'plug', ['Plug charger', 'Car charger', 'Wireless charger', 'Cable']],
        ['Headphones', 'any', ['Wired', 'Wireless earbuds', 'Over-ear']],
        ['Car holders', 'any', []],
        ['Speakers', 'any', []],
        ['Power banks', 'any', []],
    ],
    // How names already in use are sorted into those: 'is' maps a kind of accessory to its place, the rest are words to look for.
    'accessory_words' => [
        'is' => ['Wired earphones' => 'Wired', 'Headphones' => 'Over-ear', 'Bluetooth speaker' => 'Speakers', 'Power bank' => 'Power banks', 'Cable' => 'Cable', 'USB-C to USB-C cable' => 'Cable', 'USB-C to Lightning cable' => 'Cable', 'USB-A to USB-C cable' => 'Cable', 'USB-A to Lightning cable' => 'Cable', 'Case' => 'Cases and covers'],
        'Car holders' => '(?:car|dash|vent|windscreen)[\s\S]*(?:holder|mount)|(?:holder|mount)[\s\S]*\bcar',
        'Speakers' => 'speakers?',
        'Magnetic case' => 'magnetic (?:case|cover)|magsafe (?:case|cover)',
    ],

    // A price this many times above or below the middle of its own column is shown first in the check before going live.
    'odd_times' => 2.5,
];
