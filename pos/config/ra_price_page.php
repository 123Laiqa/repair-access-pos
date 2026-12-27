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

    // What Find accessories offers for the categories that fit any phone. The others come from their subcategories, for each model or plug.
    'accessory_items' => [
        'Headphones' => ['Wired' => ['Wired earphones USB-C', 'Wired earphones Lightning', 'Wired earphones 3.5mm'], 'Wireless earbuds' => ['Wireless earbuds'], 'Over-ear' => ['Headphones wired', 'Headphones wireless']],
        'Car holders' => ['' => ['Car holder', 'Magnetic car holder']],
        'Speakers' => ['' => ['Bluetooth speaker 5W', 'Bluetooth speaker 10W', 'Bluetooth speaker 20W']],
        'Power banks' => ['' => ['Power bank 5,000 mAh', 'Power bank 10,000 mAh', 'Power bank 20,000 mAh']],
    ],

    /*
     * A shop's own price search. The screen, and reading a website's rules when somebody asks, work on every shop. Reading the prices, now
     * and on time, happens only for the shops named here: "24", or "all". 0 keeps it off until the cost is agreed.
     */
    'own_search' => ['shops' => env('RA_OWN_PRICE_SEARCH_SHOPS', '0'), 'seconds_per_site' => 90],

    // A price this many times above or below the middle of its own column is shown first in the check before going live.
    'odd_times' => 2.5,
];
