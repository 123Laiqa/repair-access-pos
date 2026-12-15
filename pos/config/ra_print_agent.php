<?php

// Competitor gaps batch 9 (15 Dec 2026): print agent for receipt and label printers on the shop's own network. Off by default.
return [
    'enabled' => (bool) env('RA_PRINT_AGENT', false),
    'agents_per_shop' => 10,
    'claim_batch' => 5,
    'claim_timeout_seconds' => 300, // a claimed job the agent never confirms goes back in the queue after this
    'max_attempts' => 3,
    'keep_days' => 7,
    'width' => 48, // characters per line on an 80mm printer (font A)
    'max_bytes' => 20000,
];
