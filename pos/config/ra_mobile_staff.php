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
    // One-go list 5 (19 Dec): the admin phone app. Both off by default.
    // RA_MOBILE_PUSH: push notifications (new repair, low stock, trade order) through Expo's push service.
    // RA_MOBILE_OFFLINE_SALES: cash sales taken while the phone was offline are synced to the till when back online.
    'push' => (bool) env('RA_MOBILE_PUSH', false),
    'offline_sales' => (bool) env('RA_MOBILE_OFFLINE_SALES', false),
    'low_stock_at' => 1,
    'offline_max_age_hours' => 72,
];
