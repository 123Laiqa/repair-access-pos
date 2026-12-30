<?php

return [
    // Authenticator-app MFA for POS admins. New admins enrol at first login; existing admins at their next login.
    'mfa_enforce' => (bool) env('RA_MFA_ENFORCE', true),
    'mfa_roles' => ['super_admin', 'owner', 'manager'],
    'recovery_codes' => 8,
    // Owner, 30 Dec 2026: a shop owner or manager may skip the authenticator setup at three sign-ins, counted on the server for the web and the
    // staff phone app together (RaMfaSkips). At the fourth they must set it up. Off by default; switched off again, setup is required at once.
    'mfa_skips_enabled' => (bool) env('RA_MFA_SKIPS_ENABLED', false),
    // Shop-approved support access (CRM case → POS approval), never longer than 7 calendar days.
    'support_max_days' => 7,
    'support_handoff_ttl' => 120,

    // 0815: fewer repeat sign-ins. Both switches are off unless set; switching them on in production is a product decision.
    // "Keep me signed in" on private devices: bounded remember cookie, ended by sign-out, password reset or "sign out everywhere".
    // Simpler sign-in page: darker buttons and text, one heading. Off until the owner has seen it.
    'simple_sign_in' => (bool) env('RA_SIMPLE_SIGN_IN', false),
    'remember_enabled' => (bool) env('RA_REMEMBER_ME_ENABLED', false),
    'remember_days' => min(30, max(1, (int) env('RA_REMEMBER_DAYS', 30))),
    // "Trust this device": skip the authenticator code on that device; sensitive actions still ask for a fresh code.
    'mfa_trust_enabled' => (bool) env('RA_MFA_TRUSTED_DEVICES_ENABLED', false),
    'mfa_trust_days' => min(30, max(1, (int) env('RA_MFA_TRUST_DAYS', 30))),
    'mfa_trust_roles' => ['owner', 'manager', 'super_admin'],
    // Staging/local only: named synthetic test accounts (@example.test) skip the code until a deadline at most 7 days away.
    'staging_mfa_exempt_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_STAGING_MFA_EXEMPT_EMAILS', ''))))),
    'staging_mfa_exempt_until' => env('RA_STAGING_MFA_EXEMPT_UNTIL'),
];
