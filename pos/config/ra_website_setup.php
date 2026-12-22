<?php

return [
    // Website Management opens as guided steps (owner, 18 Dec 2026). Off = the earlier page of every setting.
    'enabled' => (bool) env('RA_WEBSITE_SETUP_STEPS', true),
    // Owner, 22 Dec 2026: Website Management opens as the theme store until the shop has chosen a theme, paying is the last
    // step, and later visits show "Change theme". Needs the Theme Store. Off by default.
    'theme_first' => (bool) env('RA_WEBSITE_THEME_FIRST', false),
];
