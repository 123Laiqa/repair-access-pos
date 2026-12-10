<?php

return [
    // 1210 / 1249: Super Admin > Master catalogue > Price drafts. Off unless set; applies to one shop's shop-wide prices only.
    'enabled' => (bool) env('RA_PRICE_DRAFTS_ENABLED', false),
];
