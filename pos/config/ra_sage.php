<?php

// Sage Accounting (UK, Business Cloud API v3.1) as an accounting export provider. Off until the owner of
// Repair Access registers a Sage developer app and sets the keys below. Each shop then signs in to its own Sage.
return [
    'enabled' => (bool) env('RA_ACCOUNTING_SAGE', false),
    'client_id' => env('SAGE_CLIENT_ID'),
    'client_secret' => env('SAGE_CLIENT_SECRET'),
    'auth_url' => 'https://www.sageone.com/oauth2/auth/central?filter=apiv3.1',
    'token_url' => 'https://oauth.accounting.sage.com/token',
    'revoke_url' => 'https://oauth.accounting.sage.com/revoke',
    'api' => 'https://api.accounting.sage.com/v3.1',
    'contact_name' => 'Repair Access POS sales',
    'contact_reference' => 'RA-POS',
];
