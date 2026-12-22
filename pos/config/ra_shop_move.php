<?php

/*
 * Moving a shop over from another POS, step by step (owner, 22 Dec call). Off for shops until the owner says; needs RA_SWITCH_IMPORT too.
 * Order: the old system's own "Allow" connection, then the shop's own export file, then a shared browser with a person helping.
 */
return [
    'enabled' => (bool) env('RA_SHOP_MOVE', false),
    // Old systems with an official "Allow" connection we have set up and tested. Empty: each one needs its own developer account first.
    'connections' => [],
    // A helper may copy the ticked lists, and the names and places of the buttons, out of the browser the owner shares
    // (owner, 22 Dec call). Off until the owner says go.
    'agent' => (bool) env('RA_SHOP_MOVE_AGENT', false),
    // Old systems whose terms forbid automated copying, even with the account owner there. These keep the export-file way.
    'agent_blocked' => ['shopify', 'square'],
    // Old systems whose current terms were read and allow an automated helper in the customer's own account. Until a system is
    // listed here only a person may help in the shared browser. Shopify's terms forbid robots and other automated means, and so did
    // Square's 2023 terms (22 Dec 2026).
    'ai_allowed' => [],
    // The layout with button places closest to what the shop is used to. Our own icons, colours and wording.
    'layouts' => [
        'repairdesk' => 'workshop',
        'repairshopr' => 'canvas-apron',
        'orderry' => 'job-order',
        'repairq' => 'brass-hook',
        'managerepairs' => 'button-tin',
        'repairflow' => 'fix-current',
        'nox' => 'night-counter',
        'fixory' => 'peg-rail',
        'mobilepos' => 'mobile-counter',
        'slickcell' => 'smooth-handset',
        'cellsmart' => 'bright-cell',
        'cellstore' => 'handset-shop',
        'repairsbook' => 'fix-diary',
        'repairkeeper' => 'fix-ledger',
        'eposnow' => 'till',
        'lightspeed' => 'long-counter',
        'shopify' => 'high-street',
        'square' => 'counter',
        'sumup' => 'tot-up',
        'zettle' => 'tillslip',
    ],
];
