<?php

return [
    'enabled' => env('CRM_SALES_INTAKE_ENABLED', false),
    // Only the centrally approved installation may submit platform sales events.
    'installation' => env('CRM_SALES_INTAKE_INSTALLATION', ''),
    'owner_id' => env('CRM_SALES_INTAKE_OWNER_ID', ''),
];
