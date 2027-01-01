<?php

// Loaded only by the disposable layout test. No application or mobile registration.
return [
    'arcade' => [
        'name' => 'Arcade', 'for' => 'Touch sales and a visual repair queue.',
        'look' => '#162943 #ffbc59 #14508a #eff5fb dm-sans 16',
        'menu' => ['checkout', 'repairs', 'stock', 'page-customers', 'overview', 'page-invoices'],
        'start' => 'checkout', 'bar' => 'rail', 'act' => 'both',
        'home' => [['buttons:6'], ['low', 'sales'], ['jobs']],
        'basket_left' => true, 'width' => 360, 'groups' => 'chips', 'tile' => 'solid', 'cols' => 3,
        'cust' => 'under', 'pay' => 'methods', 'acts' => ['discount', 'keep', 'returns', 'clear'],
        'at' => 'under', 'jobs' => 'board', 'stages' => 'chips', 'totals' => true,
    ],
    'folio' => [
        'name' => 'Folio', 'for' => 'Repair triage and a search-first sales ledger.',
        'look' => '#113e39 #116456 #15574c #faf8f1 bitter 4',
        'menu' => ['repairs', 'page-book', 'checkout', 'stock', 'overview', 'page-customers'],
        'start' => 'repairs', 'bar' => 'top', 'act' => 'book', 'find' => 'left',
        'home' => [['counts'], ['jobs', 'attention'], ['low']],
        'sale' => 'desk', 'groups' => 'none', 'lines' => 'table', 'cust' => 'main',
        'pay' => 'one', 'acts' => ['discount', 'keep', 'returns', 'clear'], 'at' => 'under',
        'jobs' => 'split', 'panel' => 'job', 'stages' => 'cards', 'job' => 'top',
    ],
];
