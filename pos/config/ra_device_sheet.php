<?php

/*
 * Buy and sell price sheet (24 Dec 2026): model x memory x condition, with what the shop pays and what it charges side by side.
 * The words, as the shop's customers read them: Sell = the customer sells to the shop. Buy = the customer buys from the shop.
 * Shops are named here: "3,24", or "all". 0 leaves every shop on the earlier device price grid.
 */
return [
    'shops' => env('RA_DEVICE_PRICE_SHEET_SHOPS', '0'),
    'models_per_page' => 8,
    // A Google Sheet holds the models that have a price, up to this many rows.
    'drive_rows' => 10000,

    /*
     * The only conditions the sheet uses. A shop keeps the ones it wants and may rename them; the key never changes.
     * 'also' = names already on shops' devices that mean the same. The owner approved the short words on
     * 24 Dec 2026. The detailed ones are a DRAFT: no shop sees them until a Super Admin approves them on the Buy and sell prices page.
     */
    'conditions' => [
        'new' => ['name' => 'Brand new', 'also' => ['new', 'sealed'],
            'short' => ['Never used. Sealed in its original box.'],
            'detailed' => ['Never opened or used', 'Sealed in its original box', 'Comes with everything the maker packed']],
        'as_new' => ['name' => 'As new', 'also' => ['like new', 'pristine'],
            'short' => ['Hardly used, with no marks. Everything works.'],
            'detailed' => ['Used for a short time, or opened and never used', 'No scratches, dents or marks on the screen or body', 'Everything works as it should']],
        'very_good' => ['name' => 'Very good', 'also' => [],
            'short' => ['Light marks that are hard to see. Everything works.'],
            'detailed' => ['Light marks you only see up close', 'No cracks, chips or dents', 'Everything works as it should']],
        'good' => ['name' => 'Good', 'also' => [],
            'short' => ['Scratches or small dents you can see, no cracks. Everything works.'],
            'detailed' => ['Scratches or small dents on the screen or body', 'No cracks in the glass', 'Everything works as it should']],
        'faulty' => ['name' => 'Faulty', 'also' => ['broken'],
            'short' => ['Cracked, damaged or not working properly.'],
            'detailed' => ['One or more faults, such as cracked glass, a weak battery or a button that does not work', 'May not turn on']],
    ],
];
