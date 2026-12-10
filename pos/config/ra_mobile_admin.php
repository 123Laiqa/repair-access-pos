<?php

// Super Admin mobile app pilot: read-only shop overview. Off unless RA_MOBILE_ADMIN_API_ENABLED=true.
return [
    'enabled' => (bool) env('RA_MOBILE_ADMIN_API_ENABLED', false),
    'challenge_minutes' => 5,
    'challenge_attempts' => 5,
    'idle_hours' => 12,     // stricter than the staff app
    'absolute_days' => 7,
];
