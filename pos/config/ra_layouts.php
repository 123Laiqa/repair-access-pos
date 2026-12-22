<?php

return [
    // Owner, 22 Dec call: simpler screens, one at a time. false brings the earlier layout of that screen back.
    'simple_checkout' => (bool) env('RA_SIMPLE_CHECKOUT', true),
    // Owner, 22 Dec call: a default layout plus others the shop can switch to. false returns every shop to the standard menu.
    'themes' => (bool) env('RA_LAYOUT_THEMES', true),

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
    // basket_left, pay_step (false, true, or 'save' for a Keep for later button beside it) and work_tabs place the Checkout buttons.
    'list' => [
        'standard' => ['name' => 'Simple', 'for' => 'Most shops. Short menu, one step at a time.', 'menu' => [], 'features' => [], 'big_tiles' => false, 'basket_left' => false, 'pay_step' => false, 'work_tabs' => false],
        'till' => ['name' => 'Till Express', 'for' => 'Busy shops selling over the counter. Checkout comes first, with big product buttons.',
            'menu' => ['checkout', 'overview', 'page-returns', 'page-customers', 'stock', 'page-reports', 'repairs'],
            'features' => ['retail-checkout', 'retail-stock', 'retail-customers', 'retail-returns', 'retail-till', 'retail-hardware', 'gift-cards', 'loyalty-points'], 'big_tiles' => true, 'basket_left' => false, 'pay_step' => true, 'work_tabs' => false],
        'workshop' => ['name' => 'Repair Station', 'for' => 'Repair shops. Booking in and the repair board come first.',
            'menu' => ['overview', 'page-book', 'page-board', 'repairs', 'checkout', 'page-customers', 'stock', 'page-purchase', 'page-reports'],
            'features' => ['retail-repairs', 'retail-checkout', 'retail-stock', 'retail-customers', 'retail-catalogue', 'retail-procurement', 'repair-pickup-codes', 'repair-diagnostics'], 'big_tiles' => false, 'basket_left' => true, 'pay_step' => false, 'work_tabs' => true],
        'counter' => ['name' => 'Chequer', 'for' => 'Small shops and stalls. Take a payment, look up a sale, see a customer.',
            'menu' => ['checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview', 'repairs'],
            'features' => ['retail-checkout', 'retail-stock', 'retail-customers', 'retail-returns', 'gift-cards', 'loyalty-points'], 'big_tiles' => true, 'basket_left' => false, 'pay_step' => 'save', 'work_tabs' => false],
    ],
];
