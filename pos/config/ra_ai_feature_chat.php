<?php

return [
    'service_trial' => false,
    'shops' => env('RA_AI_FEATURE_CHAT_SHOPS', ''),
    'worker_verifier' => env('RA_AI_FEATURE_CHAT_WORKER_SHA256', ''),
];
