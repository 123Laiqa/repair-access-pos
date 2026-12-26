<?php

/*
 * One price page (26 Dec 2026): Repairs, Buy, Sell and Accessories, with prices that wait for "Go live".
 * Buy = the customer buys from the shop. Sell = the customer sells to the shop.
 * Shops are named here: "24", or "all". 0 leaves every shop on the earlier price sheets.
 */
return [
    'shops' => env('RA_PRICE_PAGE_SHOPS', '0'),
    'per_page' => ['repairs' => 25, 'buy' => 12, 'sell' => 12],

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

    // A price this many times above or below the middle of its own column is shown first in the check before going live.
    'odd_times' => 2.5,
];
