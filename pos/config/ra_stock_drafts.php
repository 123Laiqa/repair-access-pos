<?php

return [
    // 0427 / 0438: Super Admin > Master catalogue > Stock drafts. Off unless set.
    'enabled' => (bool) env('RA_STOCK_DRAFTS_ENABLED', false),
    // The one Drive folder an agent may hand files from (folder id, not a link). Empty: agent hand-offs are refused.
    'drive_folder_id' => (string) env('RA_STOCK_DRAFTS_DRIVE_FOLDER_ID', ''),
    // Draft-only agent hand-off without a browser session: sha256 of the agent's token. Empty: the hand-off route is off.
    // Generate with `php artisan ra:stock-drafts-agent-token`; the token itself never goes in .env, Drive or chat.
    'agent_token_sha256' => strtolower((string) env('RA_STOCK_DRAFTS_AGENT_TOKEN_SHA256', '')),
    'max_rows' => 5000,
];
