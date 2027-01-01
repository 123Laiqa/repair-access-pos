<?php

// Claude works a shop's POS through one connector (owner, 31 Dec 2026). Which saves need a yes or a tap is NOT here: that is config/ra_eva_hands.php.
return [
    // The set of tools and rules every assistant gets. Raise it when a tool changes what it does or needs.
    'version' => '1.0',

    // The one address for every shop, such as https://pos.example.test. Blank: the staff address (RA_STAFF_HOST) when the portals are split, else APP_URL.
    'url' => (string) env('RA_CONNECTOR_URL', ''),

    // The thin part for each assistant. 'shops' is ids, 'all', or blank for nobody. Only these addresses may receive a sign-in.
    // 'sees' is how "Let it see customer details and sales" starts when an owner first turns the assistant on. After that the owner's own choice stays.
    'assistants' => [
        'grok' => \App\Services\Connector\PilotConnector::profile('grok', (string) env('RA_GROK_CONNECTOR_SHOPS', ''), (string) env('RA_GROK_CONNECTOR_REDIRECT', '')),
        'mistral' => \App\Services\Connector\PilotConnector::profile('mistral', (string) env('RA_MISTRAL_CONNECTOR_SHOPS', ''), (string) env('RA_MISTRAL_CONNECTOR_REDIRECT', '')),
        'perplexity' => \App\Services\Connector\PilotConnector::profile('perplexity', (string) env('RA_PERPLEXITY_CONNECTOR_SHOPS', ''), (string) env('RA_PERPLEXITY_CONNECTOR_REDIRECT', '')),
        'claude' => ['name' => 'Claude', 'shops' => (string) env('RA_CLAUDE_CONNECTOR_SHOPS', ''), 'sees' => true, // owner, 31 Dec 2026: "Yes, let Claude see them"
            'redirects' => ['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback']],
        // Copy the exact callback from ChatGPT's management page; blank stays off. DCR, POS sign-in and approval cards are shared.
        'chatgpt' => ['name' => 'ChatGPT', 'shops' => (string) env('RA_CHATGPT_CONNECTOR_SHOPS', ''), 'sees' => false,
            'redirects' => \App\Services\Connector\ChatGptConnector::redirects((string) env('RA_CHATGPT_CONNECTOR_REDIRECT', ''))],
    ],
    // Lets a program on the person's own computer connect (Claude Code, a test client). Off: only the addresses above.
    'loopback' => (bool) env('RA_CONNECTOR_LOOPBACK', false),

    'code_minutes' => 5,
    'token_minutes' => 60,
    'idle_days' => 30,   // a connection nobody used for this long must be made again
    'link_days' => 90,   // and every connection again after this
    'yes_minutes' => 30, // how long a question or a card waits for its answer
    'again_minutes' => 10, // the same save sent twice within this time is one save
    'per_minute' => 120, // calls from one connection
    'page_chars' => 14000, // the most of one page sent at a time

    // Stricter than the shared rules, never looser: also never through a connector. A customer's device passcode, saved website sign-ins,
    // keys shown on screen, and joining or signing in somewhere else.
    'person_only' => ['/pos/logins', '/pos/repairs/[0-9]+/aftercare/passcode(/show)?', '/pos/app-open', '/pos/live-support/.*', '/pos/zapier(/.*)?', '/pos/settings/(website-apis|api-keys)(/.*)?', '/pos/(seller-photo|film|supplier-invite)/.*',
        '/pos/print-agent/api/.*', '/pos/(c|w|spt-site)/.*', '/pos/email/[^/]+/password', '/pos/google-drive/picker-token', '/pos/live-support(/.*)?', '/pos/stock-drafts/drive/key(/remove)?'],
    // Opened with a plain link, but they start or change something, so they are not "just looking". By route name.
    'not_a_look' => ['*.callback', '*.connect', '*.authorize', 'ra.accounting.*.start', '*.sync', 'ra.google-connect.return', 'ra.wallet.connected', 'ra.notifications.open', 'ra.phones.trade-website.open', 'ra.trade-supplier.invite', 'ra.app.open'],
];
