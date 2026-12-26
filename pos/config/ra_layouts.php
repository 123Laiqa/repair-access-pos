<?php

return [
    // Owner, 22 Dec call: simpler screens, one at a time. false brings the earlier layout of that screen back.
    'simple_checkout' => (bool) env('RA_SIMPLE_CHECKOUT', true),
    // Owner, 22 Dec call: a default layout plus others the shop can switch to. false returns every shop to the standard menu.
    'themes' => (bool) env('RA_LAYOUT_THEMES', true),

    // Owner, 26 Dec: Repair counter and Work list on the test shop first. "24", "all", or 0 for no shop. A shop taken off this
    // list goes back to the layout it had before.
    'repair_shops' => env('RA_REPAIR_LAYOUTS_SHOPS', '0'),

    // Pages a layout may put in the menu, on top of the standard buttons. Any page of the full sidebar can be added here;
    // people only see the ones their role and the shop's features allow.
    'pages' => [
        'page-book' => ['Book Repair', '+', '/pos/repairs/fast/new'],
        'page-board' => ['Repair board', '▥', '/pos/repair-board'],
        'page-customers' => ['Customers', '☺', '/pos/customers'],
        'page-returns' => ['Returns', '↩', '/pos/returns'],
        'page-invoices' => ['Sales & invoices', '▤', '/pos/invoices'],
        'page-purchase' => ['Purchase Orders', '⇩', '/pos/purchase-orders'],
        'page-reports' => ['Reports', '▨', '/pos/reports'],
    ],

    // Names chosen by the owner, 22 Dec 2026; the trademark register check is still to do. menu = button order (the other buttons follow); features = switched on with the layout.
    // Owner, 22 Dec call: same button positions as the POS a shop is used to, but only our own icons, colours, font and wording.
    // basket_left, pay_step (false, true, 'save' for a Keep for later button beside it, or 'bar' for a bar along the bottom) and work_tabs place the Checkout buttons.
    // Where a layout can put things. Every layout starts from these and names only what differs.
    'places' => [
        'nav' => 'side',            // side, top, bottom or home (a start page of big buttons, with no menu down the side)
        'start' => 'overview',      // the page people land on: overview, checkout or repairs
        'products' => 'tiles',      // tiles, list or search (nothing shown until you type)
        'categories' => 'none',     // none, top, left, right or bottom of the products
        'search' => 'products',     // above the products, or above the basket
        'keypad' => 'none',         // none, or a number pad beside the products or the basket: a number, then a product, adds that many
        'actions' => 'none',        // other sale buttons: none, bottom, side or basket
        'repairs' => 'table',       // the repair list opens as a table, cards or a board of columns by stage
        'repair_filters' => 'bar',  // bar, tabs (stages along the top) or left
        'summary' => 'right',       // the side the status and total sit on in a repair and in booking
    ],
    'list' => [
        'standard' => ['name' => 'Simple', 'for' => 'Most shops. Short menu, one step at a time.', 'menu' => [], 'features' => [], 'big_tiles' => false, 'basket_left' => false, 'pay_step' => false, 'work_tabs' => false],
        'till' => ['name' => 'Till Express', 'for' => 'Busy shops selling over the counter. Checkout comes first, with big product buttons.',
            'type' => 'shop', 'actions' => 'basket',
            'menu' => ['checkout', 'overview', 'page-returns', 'page-customers', 'stock', 'page-reports', 'repairs'],
            'features' => ['retail-checkout', 'retail-stock', 'retail-customers', 'retail-returns', 'retail-till', 'retail-hardware', 'gift-cards', 'loyalty-points'], 'big_tiles' => true, 'basket_left' => false, 'pay_step' => true, 'work_tabs' => false],
        'workshop' => ['name' => 'Repair Station', 'for' => 'Repair shops. Booking in and the repair board come first.',
            'type' => 'repair', 'categories' => 'top', 'actions' => 'bottom',
            'menu' => ['overview', 'page-book', 'page-board', 'repairs', 'checkout', 'page-customers', 'stock', 'page-purchase', 'page-reports'],
            'features' => ['retail-repairs', 'retail-checkout', 'retail-stock', 'retail-customers', 'retail-catalogue', 'retail-procurement', 'repair-pickup-codes', 'repair-diagnostics'], 'big_tiles' => false, 'basket_left' => true, 'pay_step' => false, 'work_tabs' => true],
        'counter' => ['name' => 'Chequer', 'for' => 'Small shops and stalls. Take a payment, look up a sale, see a customer.',
            'type' => 'shop', 'nav' => 'bottom', 'categories' => 'top',
            'menu' => ['checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview', 'repairs'],
            'features' => ['retail-checkout', 'retail-stock', 'retail-customers', 'retail-returns', 'gift-cards', 'loyalty-points'], 'big_tiles' => true, 'basket_left' => false, 'pay_step' => 'save', 'work_tabs' => false],
    ] + (require __DIR__.'/ra_layouts_more.php') + (require __DIR__.'/ra_layouts2.php')['new'],
];
