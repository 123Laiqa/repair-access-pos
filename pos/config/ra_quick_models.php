<?php

// The catalogue allowlist is still required, as is the signed, active exact
// tenant/branch binding. This switch enrolls no merchant, payment method,
// credentials, service settings or main domain. House previews are POS-only.
$checkout = true === env('RA_MOBILE_BOOTH_TESTWEB', false)
    ? ['testweb.mobileboothsheffield.co.uk'=>[27,31]] : [];
if (true === env('RA_WORKING_TESTWEB_CHECKOUT', false)) {
    $checkout += [
        'testweb.5gconnect.co.uk'=>[19,23],
        'testweb.hexhalifax.co.uk'=>[20,24],
        'testweb.ifixrepairs.co.uk'=>[21,25],
        'testweb.mobilewhiz.co.uk'=>[22,26],
        'testweb.topmobilerepair.co.uk'=>[26,30], // existing independent merchant review hold remains
        'testweb.fonehutoldham.com'=>[31,35],
        'testweb.icanfix.co.uk'=>[39,44],
        'testweb.ifixscreens.uk'=>[42,47],
        'testweb.werepairanyphone.co.uk'=>[43,48],
        'testweb.westendrepairs.co.uk'=>[45,50],
    ];
}
return [
    'checkout_sites' => $checkout,
    'phonelabs' => true === env('RA_PHONELABS_QUICK_MODELS', false),
    'full_name' => true === env('RA_QUICK_MODELS_FULL_NAME', false),
    // Test websites added without a release: host=shop:branch,... See RaQuickModels::extraSites().
    'extra_sites' => (string) env('RA_TESTWEB_EXTRA_SITES', ''),
    'targets' => (string) env('RA_QUICK_MODELS_TARGETS', ''),
    // Menus, footer and booking look on every signed testweb, new shops included. Never payments or checkout.
    'all_testwebs' => true === env('RA_QUICK_MODELS_ALL', false),
];
