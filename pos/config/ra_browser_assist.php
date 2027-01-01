<?php

/*
 * Browser assist (19 Dec 2026, Taswar). A helper (Soft Access support, a shop's owner or manager, or the Repair Agent AI)
 * sees and, when allowed, controls a customer's Chrome tab through the Repair Access browser extension.
 * Nothing starts without the customer: they pair with a one-time code, then allow "view" and "control" separately,
 * and can take either back or end the session at any time. Off by default: while off every route 404s.
 * Super Admin then decides, in Browser assist settings, whether shops and the AI may start sessions.
 */
return [
    'enabled' => (bool) env('RA_BROWSER_ASSIST', false),
    'eva_trial' => false, // Synthetic tests only. No production transport.
    'trial_limits' => [],
    // Shops' owners and managers may start sessions while Super Admin has not saved its own choice yet.
    'shops_default' => (bool) env('RA_BROWSER_ASSIST_SHOPS', false),
    // Hardware gate for the internal Ollama browser (a browser the model runs on our own server). Stays off until the
    // 128 GB RAM GPU server exists; while off, Super Admin cannot switch the internal browser on.
    'internal_browser_hardware' => (bool) env('RA_OLLAMA_INTERNAL_BROWSER', false),
    // Server-only secret the AI worker sends as a Bearer token. Never commit a value.
    'ai_token' => (string) env('RA_BROWSER_ASSIST_AI_TOKEN', ''),
    'code_minutes' => 10,
    'session_minutes' => (int) env('RA_BROWSER_ASSIST_SESSION_MINUTES', 60),
    // Screen frames are kept in the cache only, for this many seconds. They are never written to the database.
    'frame_seconds' => 30,
    'frame_max_bytes' => 1500000,
    'view_kinds' => ['read_page', 'collect_table', 'collect_screen'],
    'control_kinds' => ['navigate', 'click', 'type', 'scroll', 'key', 'back'],
];
