<?php

return [
    'enabled' => env('RA_PORTAL_SEPARATION', false),
    'staff_host' => env('RA_STAFF_HOST', ''),
    'operator_host' => env('RA_OPERATOR_HOST', ''),
    // Keep active API, callback and signed-file origins during a portal move.
    // Lets the free-trial signup (/start-trial, /welcome) run on the staff portal address, where the
    // Repair Access sales site sends new customers. Off by default; only on the configured staff host itself.
    'trial_on_staff_host' => env('RA_TRIAL_ON_STAFF_HOST', false),
    // Where the static Repair Access sales site lives (host only, served over HTTPS), when it is not this
    // app's own address. Set it so the marketing links on pages the staff portal serves (the free-trial
    // pages) point at the sales site instead of this host, which does not serve /features, /pricing or
    // /demo. Empty (the default) keeps every link on the current host, exactly as before.
    'public_site_host' => env('RA_PUBLIC_SITE_HOST', ''),
    // Public, token-gated customer links that are not under /pos (newsletter unsubscribe, trade invites).
    // With the portals split these reach no host: the sales site does not run the app, and the staff and
    // operator portals only serve their own paths. On, they are served on the staff address and links
    // built outside a request point there instead of at APP_URL. Off by default: nothing changes.
    'customer_links_on_staff_host' => env('RA_CUSTOMER_LINKS_ON_STAFF_HOST', false),
    // Machine endpoints that are not under api/v1: the Zapier app's API (api/zapier/v1/*) and Meta's
    // WhatsApp webhook (hooks/whatsapp). With the portals split these reach no host - they are not under
    // pos/ or admin/, so both portals 404 them, and the api/v1 rule above does not match their paths. On,
    // they follow the same rule as api/v1: served on a RA_SERVICE_HOSTS origin only, 404 everywhere else.
    // Off by default, and inert unless RA_SERVICE_HOSTS is also set. Each endpoint keeps its own gate
    // (RA_ZAPIER, RA_WHATSAPP) and its own token or signature check; this only decides which host answers.
    'machine_endpoints_on_service_hosts' => env('RA_MACHINE_ENDPOINTS_ON_SERVICE_HOSTS', false),
    // Signed-in account self-service that sits at /account/* rather than under pos/ or admin/: the
    // sign-in devices and phones lists, sign out everywhere, the "later" button on the two-step prompt,
    // and the offline till PIN. With the portals split these match no portal's paths and so reach no
    // host, even though a signed-in member of staff is looking straight at the links. On, the session
    // and two-step paths are served on both portal addresses, beside the two-step pages they belong
    // with, and the till PIN on the staff address only, because the operator portal has no till. Off by
    // default: nothing changes. Every path keeps its own auth middleware and feature gate either way.
    'account_pages_on_portal_hosts' => env('RA_ACCOUNT_PAGES_ON_PORTAL_HOSTS', false),
    'service_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_SERVICE_HOSTS', ''))))),
];
