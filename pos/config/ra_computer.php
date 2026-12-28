<?php

// Eva and screen help on a shop's own computer, inside the desktop app (plan of 28 Dec 2026). RA_COMPUTER_SHOPS: "0", "24" or "all".
return [
    'shops' => (string) env('RA_COMPUTER_SHOPS', '0'),
    // What is built. While a part is false no switch, person or app can start it.
    'ready' => ['eva' => false, 'help' => false],
    'keep_days' => 90,
    // Never on a shop's list: systems whose terms rule out automated tools, and words that belong to paying and banking.
    'refused_sites' => ['repairdesk.co', 'shopify.com', 'myshopify.com', 'squareup.com', 'square.site', 'paypal.com', 'stripe.com', 'gocardless.com', 'worldpay.com', 'sumup.com', 'zettle.com',
        'barclays.co.uk', 'barclays.com', 'hsbc.co.uk', 'hsbc.com', 'lloydsbank.com', 'lloydsbank.co.uk', 'natwest.com', 'halifax.co.uk', 'halifax-online.co.uk', 'santander.co.uk', 'nationwide.co.uk',
        'monzo.com', 'starlingbank.com', 'revolut.com', 'tide.co', 'rbs.co.uk', 'tsb.co.uk', 'metrobankonline.co.uk', 'co-operativebank.co.uk', 'virginmoney.com', 'wise.com', 'hmrc.gov.uk', 'gov.uk'],
    'refused_words' => ['bank', 'banking'],
];
