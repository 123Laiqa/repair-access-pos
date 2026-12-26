<?php

/*
 * Second edition of the POS layouts (owner, 23 Dec 2026): every layout places its menu, till, repairs list and first page
 * differently, with our own icons, colours, open-licence fonts and wording. Only the words below are allowed as values;
 * RaLayoutTwoTest checks that, and that no two layouts share the same arrangement.
 *
 * look = menu bar colour, main button colour, link colour, page colour, font, corner size in px. Text colours are worked out from these.
 */
$shop = ['retail-checkout', 'retail-stock', 'retail-customers', 'retail-returns', 'gift-cards', 'loyalty-points'];
$repair = ['retail-repairs', 'retail-checkout', 'retail-stock', 'retail-customers', 'retail-catalogue', 'repair-pickup-codes'];
$l = fn (string $look, array $menu, array $places) => ['look' => $look, 'menu' => $menu] + $places;
$new = fn (string $type, string $name, string $for) => ['type' => $type, 'name' => $name, 'for' => $for, 'menu' => [], 'features' => $type === 'shop' ? $shop : $repair];

return [
    'places' => [
        // Menu
        'bar' => 'side',         // drawer (behind a Menu button), side, rail (icons), top, bottom, home (start page of buttons) or right
        'show' => 7,             // buttons in the menu bar before More
        'act' => 'none',         // button at the top right: none, book, sale or both
        'find' => 'center',      // where the search box sits in the header: left, center or right
        // First page: rows of blocks. A row with several blocks puts them side by side.
        'home' => [['buttons:4'], ['counts'], ['jobs']],
        // Till
        'sale' => 'tiles',       // tiles, desk (basket as a wide table with the total beside it) or form (one sheet)
        'groups' => 'tabs',      // rail, left, tabs, chips, bottom, right, drill (groups first, then products), select or none
        'tile' => 'plain',       // plain, edge, solid, photo, compact, round or list
        'cols' => 4,             // products side by side on a wide screen
        'tabs' => [],            // views above the products: popular, all, pad
        'cust' => 'top',         // customer: top (first in the basket), under (below the lines) or main (above the products)
        'pay' => 'one',          // one, save (Keep beside it), icon (a small clear button beside it), bar (along the bottom), methods (cash and card straight away) or now (always open)
        'acts' => [],            // other sale buttons: discount, customer, keep, clear, returns, book, past, gift
        'at' => 'over',          // where they sit: over (above the total), under (below it), bottom, side or top
        'hide' => false,         // the basket can be folded away
        'pad' => 'none',         // number pad: none, products or basket
        'width' => 370,          // basket width
        'lines' => 'rows',       // basket lines as rows or a table with headings
        // Repairs
        'jobs' => 'table',       // table, dense, rows, cards, board, split (jobs left, the open one right) or grouped (one block per stage) or track (every repair on a line with its four steps, booking beside it)
        'stages' => 'tabs',      // left, right, tabs, chips, cards or select
        'cols_jobs' => ['job', 'device', 'fault', 'customer', 'stage', 'due', 'price'],
        'totals' => false,       // due today, late and open work beside the heading
        'panel' => 'none',       // none, history (customer and past repairs) or job (money and next step)
        'job' => 'right',        // status and money on a repair page: right, left or top
    ],
    // Only for the shops named in ra_layouts.repair_shops.
    'gated' => ['front-desk', 'work-list'],
    'new' => [
        'front-desk' => $new('repair', 'Repair counter', 'One question first: what are we fixing? Ready, late and due today sit below.'),
        'work-list' => $new('repair', 'Work list', 'Every open repair on one line, with booking always open beside the list.'),
        'tap-board' => $new('shop', 'Tap Board', 'Big coloured buttons, with the basket and number pad on the left.'),
        'carrier-desk' => $new('shop', 'Carrier Desk', 'One search box and your numbers first. Sales on one sheet.'),
        'penny-till' => $new('shop', 'Penny Till', 'Product groups down the left, a number pad and round product buttons.'),
        'tri-bench' => $new('repair', 'Tri Bench', 'Who has which job comes first. Repairs as a board, cards or a table.'),
        'morning-bench' => $new('repair', 'Morning Bench', 'Starts with today: open work, takings, what is due and what needs you.'),
        'dial-deck' => $new('repair', 'Dial Deck', 'Large numbers first, repairs as cards.'),
        'address-book' => $new('repair', 'Address Book', 'Customers first, with their past repairs beside the list.'),
        'red-thread' => $new('repair', 'Red Thread', 'Stage cards, alerts and the repairs table on the first page.'),
        'track-shelf' => $new('repair', 'Track Shelf', 'Search first. Every repair shows its stage and its branch.'),
        'queue-desk' => $new('repair', 'Queue Desk', 'One work queue, with the open job beside it. Search to sell.'),
        'whole-bench' => $new('repair', 'Whole Bench', 'Repairs, sales and stock warnings together on the first page.'),
        'slip-folder' => $new('repair', 'Slip Folder', 'Menu along the top. Repairs first, with the total always in view.'),
        'chalk-board' => $new('repair', 'Chalk Board', 'A wide board by stage, showing who has each job and what is late.'),
        'service-bar' => $new('repair', 'Service Bar', 'One menu bar. Repairs sit in a block for each stage.'),
    ],
    'list' => [
        // Our own designs, 26 Dec 2026
        'front-desk' => $l('#10253f #ffc832 #10253f #e9eef3 inter 10', ['overview', 'repairs', 'checkout', 'page-customers', 'stock', 'page-invoices', 'page-reports'], [
            'bar' => 'side', 'show' => 5, 'home' => [['fixing'], ['lanes']], 'groups' => 'tabs', 'tile' => 'plain', 'cols' => 4, 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'over', 'jobs' => 'table', 'stages' => 'chips', 'totals' => true]),
        'work-list' => $l('#10253f #ffc832 #10253f #e9eef3 inter 10', ['repairs', 'checkout', 'page-customers', 'stock', 'overview', 'page-invoices', 'page-reports'], [
            'start' => 'repairs', 'bar' => 'bottom', 'show' => 4, 'home' => [['fixing'], ['counts'], ['buttons:6']], 'groups' => 'chips', 'tile' => 'edge', 'cols' => 4, 'cust' => 'under', 'pay' => 'methods', 'acts' => ['discount', 'keep', 'returns'], 'at' => 'under', 'jobs' => 'track', 'stages' => 'chips']),
        // Counter sales
        'till' => $l('#0d4f4a #ffb703 #0d5c55 #eef2f1 archivo 3', ['checkout', 'overview', 'page-returns', 'page-customers', 'stock', 'page-reports', 'repairs'], [
            'start' => 'checkout', 'bar' => 'drawer', 'home' => [['buttons:6'], ['counts'], ['sales']], 'groups' => 'rail', 'tile' => 'edge', 'cols' => 4, 'cust' => 'top', 'pay' => 'one',
            'acts' => ['discount', 'keep', 'returns', 'past', 'gift', 'clear'], 'at' => 'under', 'jobs' => 'table', 'stages' => 'left']),
        'counter' => $l('#ffffff #c2185b #a3124b #ffffff figtree 12', ['checkout', 'page-invoices', 'page-customers', 'repairs', 'stock', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'bottom', 'show' => 4, 'home' => [['counts'], ['sales', 'jobs']], 'groups' => 'none', 'tile' => 'solid', 'cols' => 4, 'tabs' => ['pad', 'all', 'popular'],
            'pay' => 'save', 'at' => 'under', 'hide' => true, 'width' => 350, 'jobs' => 'rows', 'stages' => 'tabs']),
        'tot-up' => $l('#101820 #1f6feb #1558c0 #f3f5f8 inter 8', ['checkout', 'page-invoices', 'stock', 'page-book', 'page-customers', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'rail', 'show' => 6, 'home' => [['counts'], ['chart', 'sales']], 'groups' => 'tabs', 'tile' => 'compact', 'cols' => 5, 'tabs' => ['all', 'pad'],
            'pay' => 'methods', 'cust' => 'under', 'jobs' => 'table', 'stages' => 'chips']),
        'high-street' => $l('#ffffff #1b6e4b #155c3e #f2f3f1 public-sans 10', ['overview', 'checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports'], [
            'bar' => 'bottom', 'show' => 5, 'home' => [['buttons:8'], ['counts', 'sales']], 'groups' => 'drill', 'tile' => 'photo', 'cols' => 4, 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'over',
            'jobs' => 'table', 'stages' => 'tabs']),
        'long-counter' => $l('#21262d #2e7d32 #256629 #f5f6f7 work-sans 4', ['checkout', 'page-reports', 'stock', 'page-customers', 'repairs', 'overview'], [
            'start' => 'checkout', 'bar' => 'side', 'search' => 'basket', 'home' => [['chart'], ['counts'], ['low', 'sales']], 'groups' => 'chips', 'tile' => 'compact', 'cols' => 5, 'cust' => 'under', 'pay' => 'one',
            'acts' => ['past', 'keep', 'discount', 'clear'], 'at' => 'top', 'width' => 420, 'jobs' => 'dense', 'stages' => 'tabs', 'cols_jobs' => ['job', 'customer', 'device', 'stage', 'due']]),
        'tillslip' => $l('#ffffff #2f3fbf #2937a6 #ffffff nunito 14', ['checkout', 'page-invoices', 'stock', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'bottom', 'show' => 4, 'home' => [['sales'], ['chart']], 'groups' => 'tabs', 'tile' => 'list', 'cust' => 'under', 'pay' => 'one', 'acts' => ['keep', 'clear'], 'at' => 'over', 'jobs' => 'rows', 'stages' => 'chips']),
        'hayfield' => $l('#17351f #2b863d #22702f #f4f6f2 rubik 10', ['checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview'], [
            'bar' => 'rail', 'home' => [['buttons:4'], ['sales', 'counts']], 'groups' => 'drill', 'tile' => 'solid', 'cols' => 3, 'cust' => 'under', 'pay' => 'save', 'at' => 'under', 'acts' => ['discount', 'returns', 'past', 'clear'], 'at' => 'bottom', 'jobs' => 'cards', 'stages' => 'tabs']),
        'loyal-till' => $l('#4a7a1f #4a7a1f #3d671a #f2f2ee mulish 4', ['checkout', 'page-invoices', 'stock', 'page-customers', 'overview', 'page-reports'], [
            'start' => 'checkout', 'bar' => 'drawer', 'home' => [['sales'], ['low']], 'groups' => 'bottom', 'tile' => 'photo', 'cols' => 5, 'cust' => 'top', 'pay' => 'save', 'at' => 'under', 'jobs' => 'rows', 'stages' => 'select']),
        'ramble' => $l('#1c2d5a #0f7c8a #0b6673 #f6f7fb dm-sans 6', ['checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'rail', 'home' => [['chart', 'counts'], ['sales']], 'groups' => 'chips', 'tile' => 'plain', 'cols' => 4, 'cust' => 'top', 'pay' => 'one', 'acts' => ['keep', 'discount', 'clear'], 'at' => 'under', 'jobs' => 'dense', 'stages' => 'chips']),
        'brass-till' => $l('#3a2c14 #a86400 #8a5200 #faf7f0 source-serif-4 5', ['stock', 'page-purchase', 'page-customers', 'checkout', 'repairs', 'page-reports', 'overview'], [
            'bar' => 'side', 'home' => [['low', 'sales'], ['counts']], 'groups' => 'select', 'tile' => 'list', 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'keep', 'returns', 'clear'], 'at' => 'over', 'lines' => 'table', 'width' => 480, 'jobs' => 'dense', 'stages' => 'select']),
        'kitbox' => $l('#5b2a55 #0b7285 #0a6274 #f3f1f4 lexend 6', ['checkout', 'stock', 'repairs', 'page-customers', 'page-purchase', 'page-invoices', 'page-reports'], [
            'bar' => 'home', 'home' => [['buttons:24']], 'groups' => 'chips', 'tile' => 'photo', 'cols' => 5, 'basket_left' => true, 'cust' => 'under', 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'under', 'pad' => 'basket', 'width' => 390, 'jobs' => 'board', 'stages' => 'select']),
        'suite-till' => $l('#f7f7f9 #c0392b #a93226 #f7f7f9 plus-jakarta-sans 6', ['checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'rail', 'home' => [['counts'], ['chart'], ['sales', 'low']], 'groups' => 'tabs', 'tile' => 'photo', 'cols' => 4, 'cust' => 'top', 'pay' => 'icon', 'jobs' => 'table', 'stages' => 'select']),
        'corner-shelf' => $l('#2b2b2b #0a7d5a #08664a #ececec ibm-plex-sans 2', ['checkout', 'page-invoices', 'stock', 'page-customers', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'drawer', 'home' => [['counts'], ['sales', 'buttons:6']], 'groups' => 'tabs', 'tile' => 'solid', 'cols' => 4, 'basket_left' => true, 'cust' => 'under', 'pay' => 'bar', 'acts' => ['discount', 'customer', 'keep', 'returns', 'past', 'gift', 'clear'], 'at' => 'side', 'width' => 340, 'jobs' => 'dense', 'stages' => 'left']),
        'dawn-till' => $l('#0f4c81 #0f7a3d #0f4c81 #eef3f8 karla 4', ['checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'top', 'search' => 'basket', 'home' => [['buttons:6'], ['chart', 'sales']], 'groups' => 'tabs', 'tile' => 'compact', 'cols' => 5, 'basket_left' => true, 'cust' => 'top', 'pay' => 'bar', 'acts' => ['discount', 'keep', 'returns', 'past', 'clear'], 'at' => 'bottom', 'lines' => 'table', 'width' => 440, 'jobs' => 'table', 'stages' => 'chips']),
        'jubilee' => $l('#1d2a44 #d2460f #b03a0c #eef0f4 outfit 8', ['overview', 'checkout', 'page-customers', 'stock', 'page-invoices', 'page-reports'], [
            'bar' => 'bottom', 'show' => 4, 'home' => [['chart', 'buttons:6'], ['counts']], 'groups' => 'chips', 'tile' => 'solid', 'cols' => 5, 'basket_left' => true, 'cust' => 'top', 'pay' => 'save', 'at' => 'under', 'acts' => ['clear', 'discount', 'returns'], 'at' => 'under', 'jobs' => 'cards', 'stages' => 'chips']),
        'classic-web' => $l('#2f4050 #1a7f6b #166a59 #f3f3f4 familjen-grotesk 3', ['overview', 'page-customers', 'stock', 'page-purchase', 'page-reports', 'checkout', 'page-invoices', 'repairs'], [
            'bar' => 'side', 'show' => 9, 'home' => [['buttons:8'], ['chart']], 'search' => 'bar', 'groups' => 'drill', 'tile' => 'plain', 'cols' => 4, 'cust' => 'top', 'pay' => 'now', 'acts' => ['keep', 'clear'], 'at' => 'top', 'lines' => 'table', 'width' => 520, 'jobs' => 'dense', 'stages' => 'chips']),
        'tap-board' => $l('#16181d #e8590c #b8440a #dfe2e7 rubik 4', ['checkout', 'page-invoices', 'stock', 'page-customers', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'drawer', 'home' => [['buttons:12']], 'groups' => 'right', 'tile' => 'solid', 'cols' => 5, 'basket_left' => true, 'cust' => 'under', 'pay' => 'methods', 'acts' => ['discount', 'keep', 'returns', 'past', 'clear'], 'at' => 'bottom', 'pad' => 'basket', 'width' => 350, 'jobs' => 'cards', 'stages' => 'left']),
        'carrier-desk' => $l('#003b5c #0077a8 #00658f #f1f5f8 public-sans 2', ['overview', 'page-customers', 'page-invoices', 'checkout', 'stock', 'page-purchase', 'page-reports'], [
            'bar' => 'top', 'home' => [['find'], ['counts'], ['chart', 'sales', 'low']], 'sale' => 'form', 'groups' => 'none', 'tile' => 'list', 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'under', 'lines' => 'table', 'jobs' => 'dense', 'stages' => 'select', 'totals' => true]),
        'penny-till' => $l('#f4efe6 #7a3e9d #67328a #fbf9f5 quicksand 16', ['checkout', 'page-invoices', 'stock', 'page-customers', 'page-reports', 'overview'], [
            'start' => 'checkout', 'bar' => 'side', 'show' => 6, 'home' => [['counts', 'buttons:4'], ['sales']], 'groups' => 'rail', 'tile' => 'round', 'cols' => 4, 'cust' => 'under', 'pay' => 'icon', 'pad' => 'products', 'acts' => ['discount', 'keep'], 'at' => 'over', 'jobs' => 'cards', 'stages' => 'select']),

        // Repair shops
        'workshop' => $l('#17233b #1e864a #1a7340 #f3f5f9 inter 6', ['overview', 'repairs', 'checkout', 'page-book', 'page-board', 'page-customers', 'stock', 'page-purchase', 'page-reports'], [
            'bar' => 'rail', 'show' => 9, 'act' => 'book', 'home' => [['counts'], ['jobs', 'attention']], 'search' => 'basket', 'work_tabs' => true, 'groups' => 'drill', 'tile' => 'plain', 'cols' => 4, 'basket_left' => true, 'cust' => 'top', 'pay' => 'bar', 'acts' => ['past', 'book', 'keep', 'discount', 'clear'], 'at' => 'bottom', 'width' => 430,
            'jobs' => 'table', 'stages' => 'chips', 'cols_jobs' => ['job', 'device', 'fault', 'customer', 'staff', 'stage', 'due', 'price']]),
        'canvas-apron' => $l('#fffdf9 #a8431f #93391a #f6f1ea ibm-plex-sans 2', ['repairs', 'page-customers', 'page-invoices', 'checkout', 'stock', 'page-reports', 'overview'], [
            'start' => 'repairs', 'bar' => 'top', 'show' => 6, 'act' => 'book', 'find' => 'right', 'home' => [['attention', 'counts'], ['jobs']], 'groups' => 'tabs', 'tile' => 'compact', 'cols' => 5, 'tabs' => ['popular', 'all'], 'cust' => 'top', 'pay' => 'methods', 'width' => 330,
            'jobs' => 'dense', 'stages' => 'chips', 'panel' => 'history', 'cols_jobs' => ['job', 'customer', 'device', 'stage', 'staff', 'due', 'price']]),
        'job-order' => $l('#ffffff #4338ab #4338ab #f1effa manrope 8', ['repairs', 'page-book', 'checkout', 'page-invoices', 'page-customers', 'stock', 'page-reports', 'overview'], [
            'start' => 'repairs', 'bar' => 'side', 'act' => 'both', 'home' => [['counts'], ['team', 'jobs']], 'sale' => 'form', 'groups' => 'none', 'cust' => 'main', 'pay' => 'one', 'acts' => ['discount', 'keep'], 'at' => 'under', 'lines' => 'table',
            'jobs' => 'board', 'stages' => 'select', 'totals' => true, 'panel' => 'job']),
        'bright-cell' => $l('#0a5fa3 #0a5fa3 #0a5590 #eaf1f7 archivo-narrow 2', ['repairs', 'checkout', 'stock', 'page-customers', 'page-invoices', 'page-purchase', 'page-reports'], [
            'bar' => 'home', 'home' => [['groups'], ['unpaid']], 'sale' => 'desk', 'groups' => 'none', 'tile' => 'list', 'cust' => 'main', 'pay' => 'bar', 'acts' => ['discount', 'keep', 'past', 'returns', 'clear'], 'at' => 'bottom', 'lines' => 'table',
            'jobs' => 'dense', 'stages' => 'tabs', 'panel' => 'job', 'cols_jobs' => ['job', 'customer', 'device', 'fault', 'branch', 'staff', 'stage', 'due', 'price']]),
        'brass-hook' => $l('#4b3a1d #8a6d1f #705715 #f7f4ec bitter 4', ['page-book', 'repairs', 'page-customers', 'page-returns', 'checkout', 'stock', 'page-reports'], [
            'bar' => 'top', 'home' => [['buttons:5'], ['find']], 'sale' => 'desk', 'groups' => 'none', 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'under', 'lines' => 'table', 'jobs' => 'table', 'stages' => 'cards']),
        'handset-shop' => $l('#12343b #c2523b #a8432e #f4f6f6 familjen-grotesk 8', ['checkout', 'page-customers', 'repairs', 'stock', 'overview', 'page-reports'], [
            'start' => 'checkout', 'bar' => 'side', 'home' => [['buttons:4', 'counts'], ['jobs', 'sales']], 'groups' => 'rail', 'tile' => 'list', 'basket_left' => false, 'cust' => 'top', 'pay' => 'now', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'over', 'lines' => 'table', 'width' => 480, 'jobs' => 'table', 'stages' => 'select']),
        'mobile-counter' => $l('#1f2430 #137a43 #11683a #f4f6f8 inter 9', ['overview', 'checkout', 'repairs', 'stock', 'page-customers', 'page-reports'], [
            'bar' => 'side', 'act' => 'book', 'home' => [['counts'], ['unpaid', 'sales']], 'work_tabs' => true, 'groups' => 'select', 'tile' => 'plain', 'cols' => 3, 'tabs' => ['all', 'popular', 'pad'], 'cust' => 'under', 'pay' => 'one', 'acts' => ['past', 'returns', 'keep', 'gift', 'discount', 'clear'], 'at' => 'top', 'width' => 400,
            'jobs' => 'table', 'stages' => 'cards', 'cols_jobs' => ['job', 'customer', 'device', 'fault', 'staff', 'stage', 'due']]),
        'peg-rail' => $l('#ffffff #1d5fd1 #1a53b6 #f6f8fb manrope 10', ['overview', 'repairs', 'checkout', 'stock', 'page-customers', 'page-reports'], [
            'bar' => 'side', 'home' => [['counts'], ['attention', 'low']], 'groups' => 'tabs', 'tile' => 'round', 'cols' => 4, 'cust' => 'under', 'pay' => 'now', 'acts' => ['discount', 'customer', 'clear'], 'at' => 'over', 'width' => 390, 'jobs' => 'table', 'stages' => 'cards', 'panel' => 'job']),
        'smooth-handset' => $l('#0b3d2e #1e9e5a #15703f #f3f8f5 sora 12', ['overview', 'checkout', 'repairs', 'stock', 'page-customers', 'page-reports'], [
            'bar' => 'top', 'show' => 5, 'home' => [['buttons:10'], ['chart', 'counts']], 'sale' => 'desk', 'groups' => 'none', 'cust' => 'main', 'pay' => 'save', 'at' => 'under', 'acts' => ['discount', 'past', 'clear'], 'at' => 'over', 'lines' => 'table', 'jobs' => 'rows', 'stages' => 'cards']),
        'night-counter' => $l('#11131a #6d4bd8 #5a3bbf #ebecf1 space-grotesk 6', ['overview', 'repairs', 'checkout', 'stock', 'page-customers', 'page-reports'], [
            'bar' => 'rail', 'show' => 6, 'act' => 'both', 'home' => [['attention'], ['counts', 'chart']], 'sale' => 'desk', 'groups' => 'none', 'cust' => 'under', 'pay' => 'methods', 'acts' => ['keep', 'clear'], 'at' => 'under', 'lines' => 'table', 'jobs' => 'grouped', 'stages' => 'chips']),
        'fix-ledger' => $l('#fbfaf6 #2f5d50 #2a5347 #fbfaf6 source-serif-4 2', ['repairs', 'page-customers', 'page-invoices', 'checkout', 'stock', 'page-purchase', 'page-reports', 'overview'], [
            'bar' => 'side', 'show' => 9, 'home' => [['counts:7'], ['unpaid'], ['jobs']], 'sale' => 'form', 'groups' => 'none', 'cust' => 'top', 'pay' => 'methods', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'under', 'lines' => 'table', 'jobs' => 'rows', 'stages' => 'left']),
        'button-tin' => $l('#24324a #e0a100 #7a5800 #f5f6f8 mulish 10', ['overview', 'checkout', 'page-book', 'repairs', 'stock', 'page-customers', 'page-reports'], [
            'bar' => 'side', 'show' => 8, 'home' => [['buttons:4'], ['attention'], ['counts:3'], ['jobs', 'low']], 'work_tabs' => true, 'groups' => 'drill', 'tile' => 'photo', 'cols' => 3, 'tabs' => ['popular', 'all'], 'cust' => 'top', 'pay' => 'now', 'acts' => ['keep', 'clear'], 'at' => 'top', 'width' => 400, 'jobs' => 'table', 'stages' => 'select',
            'cols_jobs' => ['job', 'customer', 'device', 'fault', 'stage', 'price']]),
        'fix-current' => $l('#083d77 #0b8457 #0a6d48 #f2f6fa dm-sans 12', ['overview', 'page-book', 'repairs', 'checkout', 'stock', 'page-customers', 'page-invoices', 'page-reports'], [
            'bar' => 'side', 'show' => 8, 'act' => 'book', 'home' => [['counts:4'], ['chart'], ['jobs']], 'sale' => 'desk', 'groups' => 'none', 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'clear'], 'at' => 'over', 'lines' => 'rows', 'jobs' => 'board', 'stages' => 'chips', 'job' => 'top']),
        'fix-diary' => $l('#ffffff #1b1f3b #1b1f3b #f5f5f8 plus-jakarta-sans 14', ['overview', 'page-book', 'repairs', 'checkout', 'page-invoices', 'stock', 'page-reports'], [
            'bar' => 'rail', 'home' => [['diary'], ['counts']], 'groups' => 'chips', 'tile' => 'photo', 'cols' => 4, 'cust' => 'under', 'pay' => 'save', 'at' => 'under', 'width' => 360, 'jobs' => 'dense', 'stages' => 'select', 'job' => 'left', 'cols_jobs' => ['job', 'customer', 'fault', 'device', 'due']]),
        'side-shelf' => $l('#ffffff #d6336c #b02a5b #f7f7fa karla 18', ['checkout', 'repairs', 'overview', 'page-invoices', 'page-customers', 'stock', 'page-reports'], [
            'bar' => 'top', 'show' => 4, 'home' => [['sales', 'jobs'], ['counts']], 'groups' => 'chips', 'tile' => 'round', 'cols' => 5, 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'keep'], 'at' => 'over', 'jobs' => 'rows', 'stages' => 'right']),
        'tin-drawer' => $l('#eef1f4 #14213d #14213d #ffffff work-sans 3', ['overview', 'repairs', 'page-reports', 'page-purchase', 'stock', 'page-invoices', 'checkout', 'page-customers'], [
            'bar' => 'side', 'show' => 8, 'home' => [['attention'], ['team'], ['counts']], 'sale' => 'form', 'groups' => 'none', 'cust' => 'under', 'pay' => 'one', 'acts' => ['discount', 'keep', 'past', 'clear'], 'at' => 'top', 'lines' => 'table', 'jobs' => 'dense', 'stages' => 'left', 'cols_jobs' => ['job', 'device', 'customer', 'staff', 'stage', 'due', 'price']]),
        'fix-plaza' => $l('#ffffff #0c8194 #0a6c7c #f4f8f9 nunito 14', ['overview', 'repairs', 'page-book', 'page-invoices', 'checkout', 'page-customers', 'stock'], [
            'bar' => 'side', 'act' => 'book', 'home' => [['jobs'], ['counts']], 'groups' => 'chips', 'tile' => 'edge', 'cols' => 4, 'cust' => 'top', 'pay' => 'save', 'at' => 'under', 'jobs' => 'cards', 'stages' => 'chips', 'job' => 'top']),
        'pencil-shelf' => $l('#2d3e50 #c74f00 #b04600 #f4f6f7 rubik 3', ['overview', 'page-book', 'repairs', 'checkout', 'page-customers', 'stock', 'page-reports'], [
            'bar' => 'right', 'home' => [['buttons:4'], ['jobs', 'counts']], 'groups' => 'drill', 'tile' => 'edge', 'cols' => 4, 'cust' => 'main', 'pay' => 'one', 'acts' => ['discount', 'keep', 'book', 'returns', 'past', 'clear'], 'at' => 'side', 'jobs' => 'table', 'stages' => 'left']),
        'long-shelf' => $l('#ffffff #0d7ff2 #0a63bd #f0f2f5 inter 12', ['overview', 'page-board', 'repairs', 'page-invoices', 'checkout', 'page-customers', 'stock'], [
            'bar' => 'bottom', 'show' => 5, 'act' => 'book', 'home' => [['jobs', 'diary']], 'groups' => 'chips', 'tile' => 'list', 'cust' => 'top', 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'over', 'jobs' => 'split', 'stages' => 'chips', 'panel' => 'job']),
        'bit-stage' => $l('#1a1f4b #3f51d1 #3646b8 #f4f5fb outfit 8', ['overview', 'repairs', 'page-invoices', 'page-customers', 'checkout', 'page-purchase', 'stock', 'page-reports'], [
            'bar' => 'side', 'show' => 12, 'home' => [['counts:7'], ['chart', 'team']], 'groups' => 'tabs', 'tile' => 'compact', 'cols' => 4, 'cust' => 'main', 'pay' => 'save', 'at' => 'under', 'acts' => ['discount', 'clear'], 'at' => 'over', 'jobs' => 'table', 'stages' => 'tabs', 'job' => 'left',
            'cols_jobs' => ['job', 'customer', 'device', 'fault', 'staff', 'stage', 'due', 'price']]),
        'tri-bench' => $l('#1e3a34 #dd6b20 #a94c0e #f3f6f5 lexend 8', ['overview', 'repairs', 'checkout', 'page-book', 'page-customers', 'stock', 'page-reports'], [
            'bar' => 'side', 'home' => [['team'], ['counts'], ['jobs']], 'work_tabs' => true, 'groups' => 'tabs', 'tile' => 'edge', 'cols' => 3, 'cust' => 'top', 'pay' => 'methods', 'width' => 400, 'jobs' => 'board', 'stages' => 'tabs']),
        'morning-bench' => $l('#2b1d0e #e07a1f #a65410 #fbf6f0 bricolage-grotesque 12', ['overview', 'repairs', 'page-book', 'checkout', 'page-customers', 'stock', 'page-reports'], [
            'bar' => 'rail', 'act' => 'book', 'home' => [['counts:4'], ['diary', 'attention'], ['sales']], 'groups' => 'tabs', 'tile' => 'round', 'cols' => 3, 'cust' => 'main', 'pay' => 'one', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'under', 'jobs' => 'cards', 'stages' => 'cards']),
        'dial-deck' => $l('#0f2a43 #12a150 #0f7a3e #f2f5f8 sora 16', ['overview', 'repairs', 'page-customers', 'page-invoices', 'checkout', 'stock', 'page-reports'], [
            'bar' => 'top', 'act' => 'book', 'home' => [['counts:7'], ['chart', 'team'], ['jobs']], 'groups' => 'select', 'tile' => 'solid', 'cols' => 4, 'cust' => 'under', 'pay' => 'one', 'jobs' => 'cards', 'stages' => 'select', 'totals' => true]),
        'address-book' => $l('#efe7f6 #6b3fa0 #5c3589 #faf8fc figtree 10', ['page-customers', 'repairs', 'page-book', 'page-invoices', 'checkout', 'stock', 'page-reports', 'overview'], [
            'bar' => 'side', 'home' => [['find'], ['jobs', 'unpaid']], 'sale' => 'form', 'groups' => 'none', 'cust' => 'top', 'pay' => 'save', 'acts' => ['discount', 'past', 'clear'], 'at' => 'under', 'lines' => 'rows', 'jobs' => 'rows', 'stages' => 'select', 'panel' => 'history']),
        'red-thread' => $l('#5c1010 #b3261e #96201a #faf5f4 archivo 6', ['overview', 'repairs', 'page-book', 'checkout', 'stock', 'page-customers', 'page-reports'], [
            'bar' => 'rail', 'home' => [['counts:7'], ['attention'], ['jobs']], 'groups' => 'select', 'tile' => 'edge', 'cols' => 4, 'cust' => 'under', 'pay' => 'bar', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'bottom', 'jobs' => 'dense', 'stages' => 'cards']),
        'track-shelf' => $l('#e9f0e6 #3a6b35 #315a2d #f8faf7 public-sans 8', ['repairs', 'checkout', 'page-customers', 'stock', 'page-invoices', 'page-reports', 'overview'], [
            'start' => 'repairs', 'bar' => 'top', 'find' => 'left', 'home' => [['find'], ['attention', 'jobs']], 'groups' => 'left', 'tile' => 'list', 'cust' => 'under', 'pay' => 'save', 'at' => 'under', 'acts' => ['past', 'clear'], 'at' => 'over', 'jobs' => 'table', 'stages' => 'left', 'cols_jobs' => ['job', 'customer', 'device', 'stage', 'branch', 'due', 'price']]),
        'queue-desk' => $l('#262b33 #00838f #006b75 #f2f4f5 space-grotesk 5', ['overview', 'repairs', 'checkout', 'stock', 'page-customers', 'page-invoices', 'page-reports'], [
            'bar' => 'side', 'act' => 'book', 'home' => [['attention', 'jobs'], ['low']], 'sale' => 'desk', 'groups' => 'none', 'cust' => 'under', 'pay' => 'now', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'top', 'lines' => 'table', 'jobs' => 'split', 'stages' => 'tabs', 'panel' => 'job']),
        'whole-bench' => $l('#134e4a #be4b17 #9c3b10 #f1f7f6 karla 8', ['overview', 'checkout', 'repairs', 'stock', 'page-customers', 'page-invoices', 'page-reports'], [
            'bar' => 'bottom', 'show' => 6, 'act' => 'both', 'home' => [['buttons:4'], ['jobs', 'sales', 'low']], 'groups' => 'rail', 'tile' => 'plain', 'cols' => 4, 'cust' => 'main', 'pay' => 'methods', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'over', 'jobs' => 'grouped', 'stages' => 'tabs']),
        'slip-folder' => $l('#ffffff #0b57d0 #0b57d0 #f5f7fb dm-sans 20', ['overview', 'page-customers', 'repairs', 'checkout', 'page-invoices', 'stock', 'page-reports'], [
            'start' => 'repairs', 'bar' => 'top', 'act' => 'book', 'home' => [['counts'], ['jobs', 'sales']], 'groups' => 'tabs', 'tile' => 'plain', 'cols' => 4, 'cust' => 'top', 'pay' => 'one', 'acts' => ['returns', 'discount', 'keep'], 'at' => 'bottom', 'jobs' => 'table', 'stages' => 'select', 'job' => 'left', 'cols_jobs' => ['job', 'customer', 'device', 'stage', 'staff', 'due', 'price']]),
        'chalk-board' => $l('#22302b #2a7f62 #226650 #eef2f0 bricolage-grotesque 6', ['repairs', 'page-book', 'checkout', 'stock', 'page-customers', 'page-reports', 'overview'], [
            'start' => 'repairs', 'bar' => 'rail', 'act' => 'book', 'home' => [['team', 'attention'], ['counts']], 'groups' => 'right', 'tile' => 'plain', 'cols' => 4, 'cust' => 'top', 'pay' => 'icon', 'acts' => ['discount', 'keep', 'returns'], 'at' => 'under', 'jobs' => 'board', 'stages' => 'tabs', 'totals' => true]),
        'service-bar' => $l('#33415c #33415c #2b3850 #eef0f4 ibm-plex-sans 0', ['repairs', 'page-book', 'checkout', 'page-customers', 'page-invoices', 'stock', 'page-reports', 'overview'], [
            'start' => 'repairs', 'bar' => 'top', 'show' => 8, 'home' => [['buttons:8'], ['attention']], 'groups' => 'left', 'tile' => 'compact', 'cols' => 4, 'cust' => 'main', 'pay' => 'now', 'acts' => ['discount', 'keep', 'clear'], 'at' => 'under', 'lines' => 'table', 'width' => 440, 'jobs' => 'grouped', 'stages' => 'select']),
    ],
];
