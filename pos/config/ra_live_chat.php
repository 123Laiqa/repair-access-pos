<?php

/*
 * Website live chat (17 Dec 2026 brief "Retail and trade website live chat"). Everything is off by default.
 * While "enabled" is off every live chat route 404s, the storefront carries no chat script and the POS shows
 * no Live Chat menu. A shop must also switch chat on for itself in Live Chat → Settings.
 */
return [
    'enabled' => (bool) env('RA_LIVE_CHAT_ENABLED', false),

    // While on, chat shows only on a shop's testweb or preview address, never on its main website, even for a shop
    // that has switched chat on. Off keeps chat wherever the shop's website is served by the POS.
    'test_addresses_only' => (bool) env('RA_LIVE_CHAT_TEST_ADDRESSES_ONLY', false),

    // Read-only repair price lookup used by the chat (storefront and the AI worker). Off by default.
    'quote_api_enabled' => (bool) env('RA_LIVE_CHAT_QUOTE_API_ENABLED', false),

    // Platform gate for the shop-admin "AI Chat Replies" toggle. While off, the toggle cannot be turned on and
    // the worker endpoints 404. Dot owns the Ollama prompts, knowledge and decision policy.
    'ai_available' => (bool) env('RA_LIVE_CHAT_AI_AVAILABLE', false),
    // Server-only secret the AI worker sends as a Bearer token. Never commit a value.
    'ai_worker_token' => (string) env('RA_LIVE_CHAT_AI_TOKEN', ''),
    // A claimed AI job that is not answered within this many seconds is handed to staff.
    'ai_claim_ttl' => (int) env('RA_LIVE_CHAT_AI_CLAIM_TTL', 45),

    'max_message_chars' => 2000,
    // Visitor messages per thread per minute, on top of the route throttles.
    'visitor_messages_per_minute' => 12,
    // A staff member counts as online for this many seconds after their inbox last checked in.
    'presence_seconds' => 180,
    // Closed conversations are deleted this many days after their last message (ra:live-chat-purge).
    'retention_days' => (int) env('RA_LIVE_CHAT_RETENTION_DAYS', 365),
    'staff_roles' => ['owner', 'manager', 'cashier', 'technician'],
];
