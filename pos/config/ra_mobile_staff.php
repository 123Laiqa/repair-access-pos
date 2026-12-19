<?php

// 0110 staff mobile apps: server foundation (sign-in, context switcher, revocation). Off by default.
return [
    'enabled' => (bool) env('RA_MOBILE_STAFF_API_ENABLED', false),
    // A phone sign-in always needs the authenticator code, whatever the role (stricter than the web,
    // where only owners and managers must use it). Staff without one set it up on the web first.
    'require_mfa_all_roles' => true,
    'challenge_minutes' => 5,
    'challenge_attempts' => 5,
    'idle_days' => 14,      // a phone unused this long must sign in again
    'absolute_days' => 60,  // and every phone signs in again after this
    // Staging-locked Staff test APK (16 Dec brief): comma-separated fixture emails allowed to sign in on a phone with the
    // password alone while their authenticator is off. Honoured only when APP_ENV=staging; ignored everywhere else.
    'staging_password_only' => env('RA_MOBILE_STAFF_STAGING_PASSWORD_ONLY', ''),
];
