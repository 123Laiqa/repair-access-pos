<?php

return [
    // Starter menus for new shops (17 Dec brief, item 3). Off until the owner asks for it.
    // New shops get a starter menu while this is on; shops with no style yet pick it up on their next page load (auto_assign).
    'enabled' => (bool) env('RA_STARTER_MENUS', false),
    // Owner, 18 Dec 2026: "Edit menu" on the starter sidebar (drag to reorder, switch a button off). Owners only.
    'edit_enabled' => (bool) env('RA_MENU_EDIT_ENABLED', true),
    // Shops still on the old full sidebar (no style yet) get the new menu on their next page load. Owner's own 'full' choice is kept.
    // Owner, 22 Dec call: one searchable "Plugins" button instead of Settings and Manage features. false brings both back.
    'plugins_page' => (bool) env('RA_PLUGINS_PAGE', true),
    // Owner, 30 Dec 2026: the Plugins page as cards with prices, plans and staff requests, for the shops named (24, 3,24 or all).
    'plugin_cards_shops' => (string) env('RA_PLUGIN_CARDS_SHOPS', '0'),
    'auto_assign' => (bool) env('RA_STARTER_MENUS_AUTO', true),
];
