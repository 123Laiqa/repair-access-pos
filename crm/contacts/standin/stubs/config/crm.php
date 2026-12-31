<?php

return ['office_timezone' => 'Europe/London', 'service_types' => ['pos'], 'mfa' => ['paused' => true], 'roles' => [
    'owner' => ['Owner', 'Office', ['clients.view_all', 'clients.edit', 'clients.create', 'admin.users', 'admin.integrations', 'tickets.work']],
    'clients_only' => ['Clients', 'Customer success', ['clients.open_all']],
    'support' => ['Support', 'Support', ['tickets.work']],
    'designer' => ['Designer', 'Creative', []],
]];
