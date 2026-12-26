<?php

// Eva looks things up on the web during a call (owner, 26 Dec 2026), through Google's own search. Free on Google's free plan;
// on a paid plan Google charges for searches after a monthly free number, so check that before billing is switched on.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_EVA_WEB_SHOPS', '0'),
];
