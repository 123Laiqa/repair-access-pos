<?php

return [
    // Website Management opens as guided steps (owner, 18 Dec 2026). Off = the earlier page of every setting.
    'enabled' => (bool) env('RA_WEBSITE_SETUP_STEPS', true),
];
