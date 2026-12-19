<?php

// Trade credit ("sell on account"): customers with an approved credit account take goods now and pay later.
// RA_TRADE_CREDIT is the platform switch; each shop also switches "Trade credit" on in Manage features.
// RA_TRADE_CREDIT_EMAILS sends statements and overdue reminders to customers by email and stays off
// until the owner approves customer email.
return [
    'enabled' => (bool) env('RA_TRADE_CREDIT', false),
    'emails' => (bool) env('RA_TRADE_CREDIT_EMAILS', false),
    'terms' => [7, 14, 30, 60],
    'default_terms' => 30,
    'max_limit_pence' => 100000000,
];
