<?php

// CRM staff phone app (Android/iPhone): sign-in, own tasks, follow-ups and tickets. CRM_MOBILE_API_ENABLED=false turns it off (every address answers 404).
return [
    'enabled' => (bool) env('CRM_MOBILE_API_ENABLED', true),
    'session_days' => 30,
];
