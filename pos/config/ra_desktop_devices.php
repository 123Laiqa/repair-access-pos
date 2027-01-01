<?php

// Desktop POS devices (Q-DSK-2, Q-DSK-3). Server side only; no installer is published.
return [
    // Off by default: the device API and the Devices screen answer 404 until enabled on staging.
    'enabled' => (bool) env('RA_DESKTOP_DEVICES_ENABLED', false),
    // Q-DSK-2: offline authorisation window, per shop, in hours.
    'offline_hours_default' => 12,
    'offline_hours_allowed' => [4, 12, 24],
    // A pairing code shown on the new till must be approved within this time.
    'pairing_minutes' => 15,
    // Records per sync call.
    'sync_max_records' => 50,
    // Q-DSK-4: offline till PIN. Six digits, checked on the till against a slow salted verifier.
    'pin_iterations' => 210000,
    'pin_roles' => ['owner', 'manager', 'cashier'],
    // 19 Dec call: the desktop till prints receipts and labels silently to its chosen printers (any Windows or Mac
    // printer, Brother and DYMO included) and opens the cash drawer after cash sales. Off by default.
    'document_routing' => (bool) env('RA_DESKTOP_DOCUMENT_ROUTING', false),
    'printing' => (bool) env('RA_DESKTOP_PRINTING', false),
];
