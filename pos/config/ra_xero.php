<?php

// Xero (Accounting API 2.0) as an accounting export provider. Off until the owner of Repair Access registers a
// Xero app (web app, created after 2 March 2026, so granular scopes) and sets the keys below. Each shop then signs
// in to its own Xero organisation.
return [
    'enabled' => (bool) env('RA_ACCOUNTING_XERO', false),
    'client_id' => env('XERO_CLIENT_ID'),
    'client_secret' => env('XERO_CLIENT_SECRET'),
    'auth_url' => 'https://login.xero.com/identity/connect/authorize',
    'token_url' => 'https://identity.xero.com/connect/token',
    'revoke_url' => 'https://identity.xero.com/connect/revocation',
    'connections_url' => 'https://api.xero.com/connections',
    'api' => 'https://api.xero.com/api.xro/2.0',
    'scopes' => env('XERO_SCOPES', 'offline_access accounting.invoices accounting.payments accounting.contacts accounting.settings.read'),
    'contact_name' => 'Repair Access POS sales',
];
