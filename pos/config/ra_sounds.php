<?php

return [
    // Platform (Super Admin) staff have no shop switch; their sound alerts stay off unless this is set.
    'admin_enabled' => (bool) env('RA_SOUND_ALERTS_ADMIN', false),
    // How often an open page asks for new events, in seconds.
    'poll_seconds' => 20,
];
