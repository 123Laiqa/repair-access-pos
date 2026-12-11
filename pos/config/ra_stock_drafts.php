<?php

return [
    // 0427 / 0438: Super Admin > Master catalogue > Stock drafts. Off unless set.
    'enabled' => (bool) env('RA_STOCK_DRAFTS_ENABLED', false),
    // The one Drive folder an agent may hand files from (folder id, not a link). Empty: agent hand-offs are refused.
    'drive_folder_id' => (string) env('RA_STOCK_DRAFTS_DRIVE_FOLDER_ID', ''),
    'max_rows' => 5000,
];
