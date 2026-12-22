<?php

// Page help (owner, 22 Dec 2026): Repair Access staff work on a shop's Facebook, Instagram, TikTok and Google profile,
// but only after the shop owner taps Yes. Off by default. Needs Marketing Studio (RA_MARKETING_ENABLED) as well.
return [
    'enabled' => (bool) env('RA_PAGE_HELP', false),
    // An unanswered request, and a Yes for a job done by hand, both run out after this many days.
    'answer_days' => 7,
    'job_days' => 14,
    // Shown to shops so they can give us a role on the platform itself. Never a password.
    'meta_business_id' => env('RA_PAGE_HELP_META_BUSINESS_ID'),
    'google_manager_email' => env('RA_PAGE_HELP_GOOGLE_EMAIL'),
    // routine: "Always allow" covers it. Everything else asks every time.
    // by_hand: staff do it with the role the shop gave us on the platform, then write down what they changed.
    'jobs' => [
        'post' => ['name' => 'Put up a post', 'places' => ['facebook', 'instagram', 'tiktok', 'gbp'], 'routine' => true, 'by_hand' => false],
        'comments' => ['name' => 'Reply to comments', 'places' => ['facebook', 'instagram'], 'routine' => true, 'by_hand' => true],
        'reviews' => ['name' => 'Reply to reviews', 'places' => ['facebook', 'gbp'], 'routine' => true, 'by_hand' => true],
        'photos' => ['name' => 'Add or tidy photos', 'places' => ['facebook', 'instagram', 'gbp'], 'routine' => true, 'by_hand' => true],
        'details' => ['name' => 'Change page details', 'places' => ['facebook', 'gbp'], 'routine' => false, 'by_hand' => true],
        'other' => ['name' => 'Something else', 'places' => ['facebook', 'instagram', 'gbp'], 'routine' => false, 'by_hand' => true],
    ],
];
