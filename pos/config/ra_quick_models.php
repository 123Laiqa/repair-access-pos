<?php

return [
    'phonelabs' => true === env('RA_PHONELABS_QUICK_MODELS', false),
    'full_name' => true === env('RA_QUICK_MODELS_FULL_NAME', false),
    'targets' => (string) env('RA_QUICK_MODELS_TARGETS', ''),
];
