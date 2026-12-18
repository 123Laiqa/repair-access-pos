<?php

// Competitor gaps batch 3 (15 Dec 2026): device passcodes, intake waivers and Google review requests.
// Every switch is off by default. Turn one on only on staging until the owner approves it for live shops.
return [
    'passcodes_enabled' => (bool) env('RA_REPAIR_PASSCODES', false),
    'waivers_enabled' => (bool) env('RA_REPAIR_WAIVERS', false),
    'reviews_enabled' => (bool) env('RA_REVIEW_REQUESTS', false),
    // Trustpilot Automatic Feedback Service: the shop's own Trustpilot invitation address is copied (BCC) on email
    // review requests, so Trustpilot sends its own invitation. Needs review requests on as well.
    'trustpilot_enabled' => (bool) env('RA_TRUSTPILOT', false),
    // Only ask for a review when the repair was collected in the last N days.
    'review_window_days' => (int) env('RA_REVIEW_WINDOW_DAYS', 14),
    // Opt-out links in review messages stay valid this long.
    'opt_out_link_days' => 180,
];
