<?php

return [
    // Authenticator-app MFA for POS admins. New admins enrol at first login; existing admins at their next login.
    'mfa_enforce' => (bool) env('RA_MFA_ENFORCE', true),
    'mfa_roles' => ['super_admin', 'owner', 'manager'],
    'recovery_codes' => 8,
    // Shop-approved support access (CRM case → POS approval), never longer than 7 calendar days.
    'support_max_days' => 7,
    'support_handoff_ttl' => 120,
];
