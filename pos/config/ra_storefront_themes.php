<?php

// POS Admin → Website Management → Themes. The gallery and private previews are behind `enabled`;
// publishing a theme to a shop's own connected site is a separate switch, off until the gallery is released.
return [
    'enabled' => (bool) env('RA_THEMES_ENABLED', false),
    'publish_enabled' => (bool) env('RA_THEMES_PUBLISH_ENABLED', false),
    'path' => resource_path('storefront-themes'),
];
