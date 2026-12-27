<?php

// What Eva learns in one shop (owner, 26 Dec 2026): only that shop hears it, and a copy is kept in that shop's own hosting,
// in a private folder that no website can show.
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_EVA_SHOP_NOTES_SHOPS', '0'),
    // The same for her chats (owner, 27 Dec 2026): calls as text and typed chats, kept in the shop's own hosting.
    'chats' => (string) env('RA_EVA_KEEP_CHATS_SHOPS', '0'),
    'max' => 60,       // notes in one shop
    'letters' => 400,  // letters in one note
    'folder' => 'repair-agent-eva', // in the hosting account's home, beside its website folders and never inside one
];
