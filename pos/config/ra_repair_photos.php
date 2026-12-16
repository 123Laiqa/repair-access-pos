<?php

// Device photos on repair tickets (condition at intake, during and after the repair). Off by default.
return [
    'enabled' => (bool) env('RA_REPAIR_PHOTOS', false),
    'max_kb' => (int) env('RA_REPAIR_PHOTOS_MAX_KB', 8192),
    'per_repair' => (int) env('RA_REPAIR_PHOTOS_PER_REPAIR', 30),
    // Longest side after resizing. Photos are re-saved, which also removes hidden details such as location.
    'max_side' => 2000,
];
