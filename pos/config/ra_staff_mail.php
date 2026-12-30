<?php
// Work mailboxes for the Soft Access team, made from the CRM's staff page. One domain only: our own.
return [
    'enabled' => (bool) env('RA_STAFF_MAILBOXES', false),
    'domain' => 'repairagent.uk',
    'quota_mb' => 1024,
    // Addresses the system or the whole team uses. Never made or changed from the staff page.
    'reserved' => ['support', 'admin', 'administrator', 'postmaster', 'abuse', 'hostmaster', 'webmaster', 'root', 'noreply', 'no-reply', 'mailer-daemon', 'security', 'billing', 'info', 'sales'],
];
