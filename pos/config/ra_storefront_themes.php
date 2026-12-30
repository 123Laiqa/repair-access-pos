<?php

// POS Admin → Website Management → Themes. The gallery and private previews are behind `enabled`;
// publishing a theme to a shop's own connected site is a separate switch, off until the gallery is released.
return [
    'enabled' => (bool) env('RA_THEMES_ENABLED', false),
    'publish_enabled' => (bool) env('RA_THEMES_PUBLISH_ENABLED', false),
    'path' => resource_path('storefront-themes'),
    // Theme Shop (brief 14 Dec 03:48): exclusive designs, filters, branding bar, demos. Off: the gallery stays as it was.
    'shop_enabled' => (bool) env('RA_THEME_SHOP_ENABLED', false),
    // Theme Shop (brief 14 Dec 03:48). Demo hosts: "<slug>.<demo_domain>" when set (staging only), else a path on this host.
    'demo_domain' => env('RA_THEME_DEMO_DOMAIN'),
    // Shop sites from "Use this theme": "<shop>.<sites_domain>". Recorded only on staging; no DNS or hosting is created.
    'sites_domain' => env('RA_THEME_SITES_DOMAIN'),
    // Theme Store (approved brief 16 Dec 2026). Off: "Use this theme" stays free as before.
    'store_enabled' => (bool) env('RA_THEME_STORE_ENABLED', false),
    'licence_pence' => 85000,                       // legacy fallback only: the price is Super Admin → Commercial settings (website_price_pence)
    'hold_minutes' => (int) env('RA_THEME_HOLD_MINUTES', 30),
    // Payment gateway for the Theme Store: "simulated" (staging test page) or "stripe" (Checkout on the platform account).
    'gateway' => env('RA_THEME_GATEWAY', 'simulated'),   // simulated | stripe (uses Super Admin → Platform Stripe keys) | off (paid checkout closed)
    // Product owner's go-ahead for LIVE theme charging. Test keys work without it; live keys are refused until it is true.
    'live_payments' => (bool) env('RA_THEME_LIVE_PAYMENTS', false),
    // Owner-only "Go live on my main domain". Checks DNS, ownership and SSL before switching; off by default.
    // SPT Manchester design set (18 Dec 2026): Gadget Hub, Wholesale Pro, Repair Lab, Parts Express, Fix Supply.
    // Off: the five are not listed anywhere. Listed as "packaging" (not selectable) until the live hookup is packaged.
    'spt_designs_enabled' => (bool) env('RA_SPT_DESIGNS_ENABLED', false),
    // Designs with their own page layout (owner request, 22 Dec 2026). Off until the owner has seen them.
    'layout_designs_enabled' => (bool) env('RA_THEME_LAYOUT_DESIGNS', false),
    // "Your website look": one design per shop, matched to its current website and shown only to that shop (26 Dec 2026).
    'own_look_enabled' => (bool) env('RA_THEME_OWN_LOOK', false),
    // Designs made before their shop had a POS: "design:shop number", comma separated. Not named here: hidden from everyone.
    'own_look_shops' => (string) env('RA_OWN_LOOK_SHOPS', ''),
    // A shop puts its own theme on its own main website, connecting the domain the first time (RaWebsiteLive). Off by default.
    'self_golive_enabled' => (bool) env('RA_THEME_SELF_GOLIVE', false),
    'golive_enabled' => (bool) env('RA_THEME_GOLIVE_ENABLED', false),
    'server_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('RA_THEME_SERVER_IPS', ''))))),
    'server_host' => env('RA_THEME_SERVER_HOST'),   // CNAME target accepted instead of an A record
];
