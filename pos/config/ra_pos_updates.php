<?php

return [
    // Owner-only "Update POS" and Super Admin version publishing (18 Dec brief). Off until switched on.
    'enabled' => (bool) env('RA_POS_UPDATES', false),
    // "shared": every shop runs the one web POS installation, so an update takes effect as soon as the version
    // is released on the server. "separate": this installation serves one shop and is updated by a server-side
    // agent; the button only schedules an approved update for that agent.
    'installation' => env('RA_POS_INSTALLATION', 'shared'),
    // Written by deploy/cpanel/ra-release.sh after each successful release.
    'release_file' => storage_path('app/ra-release.json'),
];
