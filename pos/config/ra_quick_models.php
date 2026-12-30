<?php

return [
    // Additional service and checkout scope. Independent of the pre-existing catalogue rollout.
    'checkout_sites' => true === env('RA_MOBILE_BOOTH_TESTWEB', false)
        ? ['testweb.mobileboothsheffield.co.uk'=>[27,31]] : [],
    'phonelabs' => true === env('RA_PHONELABS_QUICK_MODELS', false),
    'full_name' => true === env('RA_QUICK_MODELS_FULL_NAME', false),
    'targets' => (string) env('RA_QUICK_MODELS_TARGETS', ''),
];
