<?php

return [
    // Starter menus for new shops (17 Dec brief, item 3). Off until the owner asks for it.
    // Existing shops keep the menu they have; only shops created while this is on get a starter menu.
    'enabled' => (bool) env('RA_STARTER_MENUS', false),
    // Owner, 18 Dec 2026: "Edit menu" on the starter sidebar (drag to reorder, switch a button off). Owners only.
    'edit_enabled' => (bool) env('RA_MENU_EDIT_ENABLED', true),
];
