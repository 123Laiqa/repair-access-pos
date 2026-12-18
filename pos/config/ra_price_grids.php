<?php

return [
    // Owner, 18 Dec 2026: spreadsheet grids for repair prices and device buy/sell prices (same look as the parts grid).
    // Owners and managers of any shop. RA_PRICE_GRIDS_ENABLED=false hides them and the old pages stay as they were.
    'enabled' => (bool) env('RA_PRICE_GRIDS_ENABLED', true),
];
