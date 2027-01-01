<?php

// Separate from shop support credentials. Disabled unless explicitly configured on both platforms.
return [
    'enabled' => env('RA_CRM_SUPER_ADMIN_ENABLED', false),
    'crm_origin' => env('RA_CRM_SUPER_ADMIN_CRM_ORIGIN'),
    'operator_origin' => env('RA_CRM_SUPER_ADMIN_OPERATOR_ORIGIN'),
    'crm_owner_id' => env('RA_CRM_SUPER_ADMIN_CRM_OWNER_ID'),
    'pos_owner_id' => env('RA_CRM_SUPER_ADMIN_POS_OWNER_ID'),
    'crm_owner_email_sha256' => env('RA_CRM_SUPER_ADMIN_CRM_OWNER_EMAIL_SHA256'),
    'pos_owner_email_sha256' => env('RA_CRM_SUPER_ADMIN_POS_OWNER_EMAIL_SHA256'),
    'secret' => env('RA_CRM_SUPER_ADMIN_SECRET'),
];
