<?php

return [
    // Providers a shop owner may choose. Real providers stay unavailable until test organisations and
    // secure-setup credentials exist (Q-POSACC-1). Xero first, QuickBooks afterwards (Q-POSACC-2).
    'providers' => [
        'xero' => ['name' => 'Xero', 'available' => false, 'note' => 'Available after testing with a Xero test organisation.'],
        'quickbooks' => ['name' => 'QuickBooks Online', 'available' => false, 'note' => 'Available once Repair Access has an Intuit developer app.'],
    ],
    // A simulated provider for staging and tests. It can never run in production.
    'simulated' => (bool) env('RA_ACCOUNTING_SIMULATED', false) && env('APP_ENV') !== 'production',
    'simulated_organisations' => [
        ['id' => 'sim-org-1', 'name' => 'Sample Phones Ltd (test organisation)'],
        ['id' => 'sim-org-2', 'name' => 'Demo Repairs Ltd (test organisation)'],
    ],
    'max_days_per_sync' => 31,
];
