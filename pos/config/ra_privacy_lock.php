<?php

return [
    // Q-DSK-2: how long a desktop till may keep working offline before it must check in (and see a lock).
    // 12 by default; per-shop 4, 12 or 24 once the desktop app exists.
    'offline_window_hours' => (int) env('RA_PRIVACY_LOCK_OFFLINE_WINDOW_HOURS', 12),
];
