<?php

// Business Email inside POS (addendum section 2). Off by default; staging only until approved.
return [
    'enabled' => (bool) env('RA_BUSINESS_EMAIL_ENABLED', false),
    // Mail servers on private or local addresses are refused unless this is on (local test servers only).
    'allow_private_hosts' => (bool) env('RA_BUSINESS_EMAIL_ALLOW_PRIVATE_HOSTS', false),
    // Certificate checks stay on; only a local self-signed test server may switch them off.
    'verify_tls' => (bool) env('RA_BUSINESS_EMAIL_VERIFY_TLS', true),
    // Extra ports for a local test server, e.g. "3993,3465". Standard ports are always allowed.
    'extra_ports' => array_values(array_filter(array_map('intval', explode(',', (string) env('RA_BUSINESS_EMAIL_EXTRA_PORTS', ''))))),
    'timeout' => 15,
    'per_page' => 25,
    'max_attachments' => 5,
    'max_attachment_kb' => 10240,          // per file
    'max_total_attachment_kb' => 15360,    // per message
    'blocked_extensions' => ['exe', 'bat', 'cmd', 'com', 'scr', 'js', 'vbs', 'msi', 'ps1', 'jar', 'sh', 'apk', 'dll', 'hta', 'lnk'],
    // Creating new mailboxes on the hosting account needs the hosting mapping and credentials: blocked.
    'provisioning_enabled' => false,
];
