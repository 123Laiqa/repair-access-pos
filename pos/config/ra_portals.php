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
    // The public shop images at /website-media/{shop}/{file}: the logo, favicon and banner a shop
    // uploads in Website Management. They carry no session and belong to no portal, but both portals
    // show them (the logo and favicon previews on the Website settings page, the branding bar and cards
    // in the Theme gallery) and the website API hands their URLs to a shop's own storefront, built on
    // whichever host answered that API call. With the portals split the path matches no allow-list, so
    // every one of those images 404s. On, it is served on both portal addresses and on a service origin,
    // exactly as storage/* already is. Off by default: nothing changes. The controller keeps its own
    // filename and existence checks either way, so this only decides which host answers.
    'website_media_on_portal_hosts' => env('RA_WEBSITE_MEDIA_ON_PORTAL_HOSTS', false),
    // The Theme Store's preview and demo pages: /storefront-preview/{token}/* (a shop's private
    // staging preview of its own storefront, linked from Website Management) and /theme-demo/* (the
    // public sample-data demos behind "Live demo" in the gallery and "Open demo" in the Super Admin
    // theme catalogue). Neither sits under pos/ or admin/, so the split strands both: the links are on
    // the portal pages, and the pages they open 404. On, the demos are served on both portal addresses
    // and the private preview on the staff address only, and when RA_THEME_DEMO_DOMAIN is set, a host
    // under that demo domain serves the demos too - the address RaThemeShop::demoUrl() itself builds.
    // Off by default. Each page keeps its own feature gate (RA_THEMES_ENABLED, RA_THEME_SHOP_ENABLED,
    // RA_STOREFRONT_PREVIEW_ENABLED) and the preview keeps its signed-token check.
    'theme_pages_on_portal_hosts' => env('RA_THEME_PAGES_ON_PORTAL_HOSTS', false),
    // The authenticated supplier product image at /wholesale/verified-image/{id}. It is a staff path,
    // and the staff pages that show it (the wholesale product details and the supplier's own submission
    // history) are served correctly. The Super Admin image-review page at admin/wholesale/image-reviews
    // shows the same image, so with the portals split every photo on the page a reviewer has to look at
    // is a broken image. On, the path is served on both portal addresses; off by default, which leaves
    // it staff-only exactly as today. The controller keeps its own signed-in role check (super admin,
    // the submitting supplier, or a buyer of an approved image) and its filename and existence checks,
    // so this only decides which host answers.
    'verified_images_on_portal_hosts' => env('RA_VERIFIED_IMAGES_ON_PORTAL_HOSTS', false),
    // The provider webhook addresses the POS prints for an operator to paste into Stripe's and Dojo's
    // own dashboards. Both are payments/* paths, which with the portals split are served ONLY on a
    // RA_SERVICE_HOSTS origin - but route() builds them on whichever portal address the operator is
    // reading, so the address on screen is one the provider will get a 404 from. On, these two
    // addresses are printed on the first configured service host. Off by default, and inert unless
    // RA_SERVICE_HOSTS is set. This changes only the address shown; it opens no route and moves no
    // endpoint, and the webhooks keep their own signature checks.
    'provider_webhook_urls_on_service_host' => env('RA_PROVIDER_WEBHOOK_URLS_ON_SERVICE_HOST', false),
    'service_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_SERVICE_HOSTS', ''))))),
];
