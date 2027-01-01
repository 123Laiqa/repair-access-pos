<?php

/*
 * One price page (26 Dec 2026): Repairs, Buy, Sell and Accessories, with prices that wait for "Go live".
 * Buy = the customer buys from the shop. Sell = the customer sells to the shop.
 * Shops are named here: "24", or "all". 0 leaves every shop on the earlier price sheets.
 */
return [
    'card_shops' => env('RA_CATALOGUE_CARD_SHOPS', ''), // Explicit shop IDs only.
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
     * Accessories by type, length and power (30 Dec 2026): sort a mixed list, more types for each model, cables by length, chargers by
     * power, tablets, and more categories. Shops are named here: "24", or "all". 0 leaves the Accessories tab as it was.
     */
    'accessory_types' => [
        'shops' => env('RA_ACCESSORY_TYPES_SHOPS', '0'),
        // A usual category under a new name. A shop that has the old name keeps it, and it counts as the same one.
        'names' => ['Chargers' => 'Chargers and cables'],
        // Types a shop can tick beside the ones it starts with.
        'more' => [
            'Cases and covers' => ['Slim or patterned case', 'Case and screen protector set'],
            'Screen protectors' => ['Pack of 2 or 3', 'Privacy glass pack', 'Film', 'Privacy film', 'Back protector', 'Front and back set'],
        ],
        'tablet' => ['Cases and covers' => ['Tablet case'], 'Screen protectors' => ['Tablet screen protector']],
        // Under "You can add" until the shop uses one. They fit any phone.
        'add' => ['Adapters', 'Memory cards', 'Stands', 'Watch straps', 'Straps and grips', 'Trackers'],
        // Only in Find accessories.
        'find' => ['Creator items', 'Film cut to size'],
        // The usual items in the categories that fit any phone.
        'items' => [
            'Chargers and cables' => ['Wireless charger' => ['Wireless charging pad', 'Wireless charging stand', 'Magnetic wireless charger', '2-in-1 wireless charger', '3-in-1 wireless charger'], 'Car charger' => ['Car charger up to 24W', 'Car charger 25W and over']],
            'Headphones' => ['Wired' => ['Wired earphones USB-C', 'Wired earphones Lightning', 'Wired earphones 3.5mm'], 'Wireless earbuds' => ['Wireless earbuds', 'AirPods 4', 'AirPods Pro', 'Case for earbuds'], 'Over-ear' => ['Headphones wired', 'Headphones wireless']],
            'Car holders' => ['' => ['Car holder', 'Magnetic car holder', 'Air vent holder', 'Dashboard or windscreen holder', 'Wireless charging car holder', 'Bluetooth FM transmitter']],
            'Speakers' => ['' => ['Bluetooth speaker', 'Bluetooth speaker 5W', 'Bluetooth speaker 10W', 'Bluetooth speaker 20W']],
            'Power banks' => ['' => ['Power bank 5,000 mAh', 'Power bank 10,000 mAh', 'Power bank 20,000 mAh', 'Power bank 25,000 mAh and over', 'Magnetic power bank 5,000 mAh', 'Magnetic power bank 10,000 mAh', 'Magnetic power bank 20,000 mAh', 'Apple magnetic battery']],
            'Adapters' => ['' => ['Headphone adapter, Lightning', 'Headphone adapter, USB-C', 'Headphone splitter', 'USB, USB-C or OTG adapter', 'HDMI cable', 'HDMI or multi-port adapter', 'Memory card reader', 'Travel adapter']],
            'Memory cards' => ['' => ['microSD card 64GB', 'microSD card 128GB', 'microSD card 256GB', 'microSD card 512GB']],
            'Stands' => ['' => ['Phone or tablet stand', 'Bike holder']],
            'Watch straps' => ['' => ['Apple own-brand watch strap', 'Watch charger', 'Watch screen protector or case']],
            'Straps and grips' => ['' => ['Phone grip or ring', 'Magnetic card holder', 'Sports armband', 'Universal phone pouch']],
            'Trackers' => ['' => ['Apple AirTag', 'Bluetooth tracker']],
            'Creator items' => ['' => ['Clip-on or wireless microphone', 'Selfie stick, tripod or light']],
            'Film cut to size' => ['' => ['Film cut to size', 'Privacy film cut to size']],
        ],
        // The two tables that do not go by model. A line's note is shown under it.
        'tables' => [
            'cable' => [
                'rows' => ['USB-C to USB-C' => 'iPhone 15 and newer, most Android phones', 'USB to USB-C' => 'Most Android phones', 'USB-C to Lightning' => 'iPhone 14 and older', 'USB to Lightning' => 'iPhone 14 and older', 'USB to Micro USB' => 'Older Android phones', '2-in-1 cable' => null, '3-in-1 cable' => null, 'Aux cable' => null],
                'columns' => ['short' => 'Short', '1m' => '1 metre', '2m' => '2 metres', '3m' => '3 metres or more'],
            ],
            'power' => [
                'rows' => ['Up to 12W' => 'Older phones', '15W to 25W' => 'Most phones', '30W to 45W' => 'Large phones and tablets', '60W and over' => 'Laptops too'],
                'columns' => ['plug' => 'Plug only', 'set' => 'With cable'],
            ],
        ],
        // The list of suggested prices has its own words for some of these: our item => its item.
        'suggested_as' => [
            'slim or patterned case' => 'cases: slim or patterned case', 'case and screen protector set' => 'case and screen protector sets: case and screen protector set',
            'pack of 2 or 3' => 'screen protectors: tempered glass, pack of 2 or 3', 'privacy glass pack' => 'screen protectors: privacy glass, pack of 2 or 3', 'film' => 'screen protectors: film screen protector', 'privacy film' => 'screen protectors: privacy film',
            'back protector' => 'screen protectors: back glass protector', 'front and back set' => 'screen protectors: front and back protector set',
            'tablet case' => 'tablet accessories: tablet case', 'tablet screen protector' => 'tablet accessories: tablet screen protector',
            'cable usb-c to usb-c|short' => 'cables: usb-c to usb-c, short, under 0.8m', 'cable usb-c to usb-c|1m' => 'cables: usb-c to usb-c, up to 1.2m', 'cable usb-c to usb-c|2m' => 'cables: usb-c to usb-c, 1.5m to 2m', 'cable usb-c to usb-c|3m' => 'cables: usb-c to usb-c, 3m and longer',
            'cable usb to usb-c|1m' => 'cables: usb to usb-c, up to 1.2m', 'cable usb to usb-c|2m' => 'cables: usb to usb-c, 1.5m to 2m', 'cable usb to usb-c|3m' => 'cables: usb to usb-c, 3m and longer',
            'cable usb-c to lightning|short' => 'cables: usb-c to lightning, short, under 0.8m', 'cable usb-c to lightning|1m' => 'cables: usb-c to lightning, up to 1.2m', 'cable usb-c to lightning|2m' => 'cables: usb-c to lightning, 1.5m to 2m', 'cable usb-c to lightning|3m' => 'cables: usb-c to lightning, 3m and longer',
            'cable usb to lightning|short' => 'cables: usb to lightning, short, under 0.8m', 'cable usb to lightning|1m' => 'cables: usb to lightning, up to 1.2m', 'cable usb to lightning|2m' => 'cables: usb to lightning, 1.5m to 2m', 'cable usb to lightning|3m' => 'cables: usb to lightning, 3m and longer',
            'cable usb to micro usb|short' => 'cables: usb to micro usb, short, under 0.8m', 'cable usb to micro usb|1m' => 'cables: usb to micro usb, up to 1.2m', 'cable usb to micro usb|2m' => 'cables: usb to micro usb, 1.5m to 2m', 'cable usb to micro usb|3m' => 'cables: usb to micro usb, 3m and longer',
            // These three have no length in the list, so they stand under 1 metre.
            'cable 2-in-1 cable|1m' => 'cables: 2-in-1 charging cable', 'cable 3-in-1 cable|1m' => 'cables: 3-in-1 charging cable', 'cable aux cable|1m' => 'cables: aux cable or headphone extension',
            'power up to 12w|plug' => 'plug chargers: plug charger, up to 12w', 'power 15w to 25w|plug' => 'plug chargers: plug charger, 15w to 25w', 'power 30w to 45w|plug' => 'plug chargers: plug charger, 30w to 45w', 'power 60w and over|plug' => 'plug chargers: plug charger, 60w and over',
            'power 15w to 25w|set' => 'plug chargers: plug charger with cable, 15w to 25w', 'power 30w to 45w|set' => 'plug chargers: plug charger with cable, 30w to 45w', 'power 60w and over|set' => 'plug chargers: plug charger with cable, 60w and over',
            'wireless charging pad' => 'wireless chargers: wireless charging pad', 'wireless charging stand' => 'wireless chargers: wireless charging stand', 'magnetic wireless charger' => 'wireless chargers: magnetic wireless charger', '2-in-1 wireless charger' => 'wireless chargers: 2-in-1 wireless charger', '3-in-1 wireless charger' => 'wireless chargers: 3-in-1 wireless charger',
            'car charger up to 24w' => 'car chargers and holders: car charger, up to 24w', 'car charger 25w and over' => 'car chargers and holders: car charger, 25w and over',
            'airpods 4' => 'earphones and headphones: airpods 4', 'airpods pro' => 'earphones and headphones: airpods pro', 'case for earbuds' => 'earphones and headphones: case for earbuds',
            'car holder' => 'car chargers and holders: car holder, other', 'air vent holder' => 'car chargers and holders: air vent holder', 'dashboard or windscreen holder' => 'car chargers and holders: dashboard or windscreen holder', 'wireless charging car holder' => 'car chargers and holders: wireless charging car holder', 'bluetooth fm transmitter' => 'car chargers and holders: bluetooth fm transmitter',
            'bluetooth speaker' => 'speakers: bluetooth speaker',
            'power bank 5,000 mah' => 'power banks: up to 5,000mah', 'power bank 25,000 mah and over' => 'power banks: 25,000mah and over', 'magnetic power bank 5,000 mah' => 'power banks: up to 5,000mah, wireless or magnetic', 'magnetic power bank 10,000 mah' => 'power banks: 10,000mah, wireless or magnetic', 'magnetic power bank 20,000 mah' => 'power banks: 20,000mah, wireless or magnetic', 'apple magnetic battery' => "power banks: apple's own magnetic battery",
            'headphone adapter, lightning' => 'adapters: headphone adapter, lightning', 'headphone adapter, usb-c' => 'adapters: headphone adapter, usb-c', 'headphone splitter' => 'adapters: headphone splitter', 'usb, usb-c or otg adapter' => 'adapters: usb, usb-c or otg adapter',
            'hdmi cable' => 'adapters: hdmi cable', 'hdmi or multi-port adapter' => 'adapters: hdmi or multi-port adapter', 'memory card reader' => 'adapters: memory card reader', 'travel adapter' => 'adapters: travel adapter',
            'microsd card 64gb' => 'memory cards: microsd card, 64gb', 'microsd card 128gb' => 'memory cards: microsd card, 128gb', 'microsd card 256gb' => 'memory cards: microsd card, 256gb', 'microsd card 512gb' => 'memory cards: microsd card, 512gb',
            'phone or tablet stand' => 'stands and holders: phone or tablet stand', 'bike holder' => 'stands and holders: bike holder',
            'apple own-brand watch strap' => "watch accessories: apple's own watch strap", 'watch charger' => 'watch accessories: watch charger', 'watch screen protector or case' => 'watch accessories: watch screen protector or case',
            'phone grip or ring' => 'bags, straps and grips: phone grip or ring', 'magnetic card holder' => 'bags, straps and grips: magnetic card holder', 'sports armband' => 'bags, straps and grips: sports armband', 'universal phone pouch' => 'bags, straps and grips: universal phone pouch',
            'apple airtag' => 'trackers: apple airtag', 'bluetooth tracker' => 'trackers: bluetooth tracker',
            'clip-on or wireless microphone' => 'creator items: clip-on or wireless microphone', 'selfie stick, tripod or light' => 'creator items: selfie stick, tripod or light',
            'film cut to size' => 'screen protectors: film cut to size, any phone', 'privacy film cut to size' => 'screen protectors: film cut to size, any phone (privacy)',
        ],
    ],

    /*
     * A shop's own price search. The screen, and reading a website's rules when somebody asks, work on every shop. Reading the prices, now
     * and on time, happens only for the shops named here: "24", or "all". 0 keeps it off until the cost is agreed.
     */
    'own_search' => ['shops' => env('RA_OWN_PRICE_SEARCH_SHOPS', '0'), 'seconds_per_site' => 90],

    // A price this many times above or below the middle of its own column is shown first in the check before going live.
    'odd_times' => 2.5,
];
