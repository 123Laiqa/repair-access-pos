<?php

// Owner's list, 18 Dec 2026. Both switches are off by default; turning them off puts the old screens back.
return [
    // Repairs > Manage repair prices as a spreadsheet-style grid (models down the side, repairs across the top),
    // with "Ask for quote" per cell. Quote-only repairs show on the website as an "Ask for quote" card.
    'repair_price_grid' => (bool) env('RA_REPAIR_PRICE_GRID_ENABLED', false),

    // Add stock as a short step-by-step flow (find product, how many, why, check and save).
    'stock_wizard' => (bool) env('RA_STOCK_WIZARD_ENABLED', false),
];
