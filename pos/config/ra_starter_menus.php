<?php

return [
    // Starter menus for new shops (17 Dec brief, item 3). Off until the owner asks for it.
    // Existing shops keep the menu they have; only shops created while this is on get a starter menu.
    'enabled' => (bool) env('RA_STARTER_MENUS', false),
];
