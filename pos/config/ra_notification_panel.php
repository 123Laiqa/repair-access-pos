<?php

return [
    // The notification bell opens a compact panel of unread items. Off until the owner switches it on.
    'enabled' => (bool) env('RA_NOTIFICATION_PANEL', false),
    // Most items listed in the panel at once.
    'limit' => 8,
];
