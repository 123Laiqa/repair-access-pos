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
    'service_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_SERVICE_HOSTS', ''))))),
];
