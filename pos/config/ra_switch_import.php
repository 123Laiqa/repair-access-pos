<?php

return [
    // Owner-only import of customers and repair tickets exported from another repair POS.
    // Needs no outside account. Switch off with RA_SWITCH_IMPORT=false.
    'enabled' => env('RA_SWITCH_IMPORT', false),
    'max_rows' => 5000,
    'max_columns' => 60,
    'max_file_kb' => 5120,
];
