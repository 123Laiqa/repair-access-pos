<?php

return [
    // Q-SUP-2 phase 1: "Share POS only", a read-only mirror of the POS page relayed through the POS server.
    // Off unless switched on per environment. No relay provider, no voice, no screen capture, no remote control.
    'enabled' => (bool) env('RA_LIVE_SUPPORT_ENABLED', false),
    'session_minutes' => 30,       // a session ends this long after it starts
    'join_minutes' => 10,          // the code must be used within this time
    'stale_seconds' => 90,         // no POS page for this long ends the session ("left POS")
    'frame_seconds' => 120,        // how long the last mirror frame is kept in cache; it is never written to the database
    'frame_max_bytes' => 400000,
];
