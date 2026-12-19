<?php

// Google Drive and Sheets connector (Taswar, 19 Dec). Off by default. Each shop connects its own Google account;
// the POS keeps a folder of Google Sheets (Prices, Stock, Products, Reports). Scope drive.file: the POS sees only the
// files it created, never the rest of the shop's Drive. Needs a Google Cloud OAuth client owned by Repair Access
// with the Drive and Sheets APIs enabled (the Calendar client can be reused if both APIs are on it).
return [
    'enabled' => (bool) env('RA_GOOGLE_DRIVE', false),
    'client_id' => env('GOOGLE_DRIVE_CLIENT_ID', env('GOOGLE_CALENDAR_CLIENT_ID')),
    'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET', env('GOOGLE_CALENDAR_CLIENT_SECRET')),
    'scope' => 'https://www.googleapis.com/auth/drive.file',
    'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
    'token_url' => 'https://oauth2.googleapis.com/token',
    'drive_api' => 'https://www.googleapis.com/drive/v3',
    'sheets_api' => 'https://sheets.googleapis.com/v4/spreadsheets',
    'timeout_seconds' => 20,
    'max_rows' => 3000,
    // Price checks: a price above this, or one that moves more than jump_factor times up or down, waits for approval in the POS.
    'max_price_pence' => 500000,
    'jump_factor' => 3,
    'max_quantity' => 100000,
];
