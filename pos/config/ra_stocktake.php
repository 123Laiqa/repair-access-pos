<?php

// Stocktake while the till stays open. Off by default.
return [
    'enabled' => (bool) env('RA_STOCKTAKE', false),
];
