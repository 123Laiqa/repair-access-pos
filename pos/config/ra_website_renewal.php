<?php

return [
    // Q-WEB-3. Off unless switched on per environment: with it off, renewal state is recorded and shown
    // but the public website is never taken offline.
    'enforce' => (bool) env('RA_WEBSITE_RENEWAL_ENFORCE', false),
    'grace_days' => 14,
];
