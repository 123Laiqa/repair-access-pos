<?php

// QuickBooks Online (Accounting API v3) as an accounting export provider. Off until Repair Access registers an Intuit
// app and sets the keys below. Each shop then signs in to its own UK QuickBooks company.
// Use RA_QUICKBOOKS_API=https://sandbox-quickbooks.api.intuit.com with a sandbox company for staging.
return [
    'enabled' => (bool) env('RA_ACCOUNTING_QUICKBOOKS', false),
    'client_id' => env('QUICKBOOKS_CLIENT_ID'),
    'client_secret' => env('QUICKBOOKS_CLIENT_SECRET'),
    'auth_url' => 'https://appcenter.intuit.com/connect/oauth2',
    'token_url' => 'https://oauth.platform.intuit.com/oauth2/v1/tokens/bearer',
    'revoke_url' => 'https://developer.api.intuit.com/v2/oauth2/tokens/revoke',
    'api' => env('RA_QUICKBOOKS_API', 'https://quickbooks.api.intuit.com'),
    'minor_version' => 75,
    'scopes' => 'com.intuit.quickbooks.accounting',
    'customer_name' => 'Repair Access POS sales',
];
