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
    // Creating new mailboxes on the shop's hosting account (WHM driver, server-only token). Off until the owner
    // approves it for live; while off, requests are saved as "Waiting: not set up yet".
    'provisioning_enabled' => (bool) env('RA_EMAIL_PROVISIONING_ENABLED', false),
    // 'whm': create mailboxes on our own cPanel hosting through the WHM token, independent of RA_HOSTING_DRIVER.
    'provision_driver' => env('RA_EMAIL_PROVISION_DRIVER'),
    // Mail server name for new mailboxes (IMAP/SMTP). Empty = mail.<domain>. Set to the hosting server's own name
    // when mail.<domain> has no certificate.
    'provision_mail_host' => env('RA_EMAIL_PROVISION_MAIL_HOST'),
    // Mailbox size for new addresses, in MB.
    'provision_quota_mb' => (int) env('RA_EMAIL_PROVISION_QUOTA_MB', 2048),

    // Email Management hub (17 Dec 2026 brief): templates, auto-replies, signatures, From selector and new-address
    // requests. Needs `enabled` as well. Off by default; while off, Business Email behaves exactly as before.
    'management_enabled' => (bool) env('RA_EMAIL_MANAGEMENT_ENABLED', false),
    // Compose shows templates in the shop's email design and sends them as designed (HTML) emails, with a customer
    // picker that fills them in (owner, 23 Dec 2026). Set to false to go back to the plain-text compose box.
    'designed_compose' => (bool) env('RA_EMAIL_DESIGNED_COMPOSE', true),
    // Mailboxes a shop may have (connected plus requested). Shown as "N of M mailboxes used".
    'mailbox_limit' => (int) env('RA_EMAIL_MAILBOX_LIMIT', 5),
    // Auto-replies: at most one reply to the same sender per rule in this many minutes, newest inbox messages scanned per run.
    'auto_reply_cooldown_minutes' => 1440,
    'auto_reply_scan_limit' => 25,

    // Owner's list, 18 Dec 2026. All off by default.
    // Mailbox button opens the default mailbox's inbox (Inbox, Sent, Compose); mailboxes, signatures and templates
    // move behind a Settings link.
    'inbox_first' => (bool) env('RA_EMAIL_INBOX_FIRST', false),
    // Ask for pos@<main domain> when a shop signs up (and by `ra:email:default-mailbox`). Creating it on the hosting
    // still needs RA_EMAIL_PROVISIONING_ENABLED; until then the request waits as "not set up yet".
    'default_pos_mailbox' => (bool) env('RA_EMAIL_DEFAULT_POS_MAILBOX', false),
    // Website enquiries (Ask for quote, Can't find my device, contact) are emailed to pos@<main domain>.
    'website_enquiries' => (bool) env('RA_WEBSITE_ENQUIRIES_TO_MAILBOX', false),
    // Mailbox charging (18 Dec 2026). Super Admin sets a price and free trial per mailbox under Mailbox settings;
    // nothing is charged while this is off, so shops create mailboxes free. Turning it on needs the owner's approval.
    'charging_enabled' => (bool) env('RA_MAILBOX_CHARGING_ENABLED', false),
];
