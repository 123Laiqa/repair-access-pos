<?php
return [
    // Operator arming only. Turning this off never removes an existing owner gate.
    'enabled' => env('RA_CUSTOMER_HANDOVER_ENABLED', false),
    // Explicit prepared shop:owner IDs, not a wildcard or all existing shops.
    'owners' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_CUSTOMER_HANDOVER_OWNERS', ''))))),
];
