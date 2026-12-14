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
];
