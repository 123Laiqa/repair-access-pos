<?php

// Eva and screen help on a shop's own computer, inside the desktop app (plan of 28 Dec 2026). RA_COMPUTER_SHOPS: "0", "24" or "all".
return [
    'shops' => (string) env('RA_COMPUTER_SHOPS', '0'),
    // What is built. While a part is false no switch, person or app can start it. Screen help passed its tests on 31 Dec 2026.
    'ready' => ['eva' => false, 'help' => true],
    // Screen help. The people at Repair Access who may see a shop's screen after it presses Allow: their login numbers, such as "5,9". "0" is nobody.
    'helpers' => (string) env('RA_COMPUTER_HELPERS', '0'),
    'pictures' => '/dev/shm',      // must be a folder kept in memory: screen help refuses to start anywhere else
    'picture_seconds' => 5,        // an older picture is never shown
    'picture_max_bytes' => 700000,
    'help_app' => '0.3.0',         // the first app that can ask the shop to allow it
    'keep_days' => 90,
    // Never on a shop's list: systems whose terms rule out automated tools, and words that belong to paying and banking.
    'refused_sites' => ['repairdesk.co', 'shopify.com', 'myshopify.com', 'squareup.com', 'square.site', 'paypal.com', 'stripe.com', 'gocardless.com', 'worldpay.com', 'sumup.com', 'zettle.com',
        'barclays.co.uk', 'barclays.com', 'hsbc.co.uk', 'hsbc.com', 'lloydsbank.com', 'lloydsbank.co.uk', 'natwest.com', 'halifax.co.uk', 'halifax-online.co.uk', 'santander.co.uk', 'nationwide.co.uk',
        'monzo.com', 'starlingbank.com', 'revolut.com', 'tide.co', 'rbs.co.uk', 'tsb.co.uk', 'metrobankonline.co.uk', 'co-operativebank.co.uk', 'virginmoney.com', 'wise.com', 'hmrc.gov.uk', 'gov.uk'],
    'refused_words' => ['bank', 'banking'],
];
