<?php

/*
 * Video maker (24 Dec 2026): a short video for social media in five steps. It is put together in the shop's own browser from
 * a clip the shop films, so no AI service is used and nothing is charged. Shops are named here: "3,24", or "all". 0 is off.
 */
return [
    'shops' => env('RA_VIDEO_MAKER_SHOPS', '0'),
    'clip_seconds' => 15,
    'film_minutes' => 15,          // how long the phone's filming link works
    'clip_max_mb' => 80,
    'final_max_mb' => 60,
    'share_max_mb' => 80,          // a clip offered in the video store
    'keep_videos' => 30,           // finished videos a shop can keep
    'ratings_needed' => 3,         // fewer real ratings than this show no stars
    'templates' => [
        'happy-customer' => ['name' => 'Happy customer', 'group' => 'customers', 'about' => 'Film your customer for 15 seconds. We do all the editing.',
            'ask' => 'Ask your customer', 'say' => 'What did we fix?', 'person' => true, 'start' => 'Another happy customer', 'line' => 'Fixed today'],
        'before-and-after' => ['name' => 'Before and after', 'group' => 'repairs', 'about' => 'Film the broken phone, then the fixed one, in 15 seconds. We do all the editing.',
            'ask' => 'Broken phone first', 'say' => 'Then show it fixed', 'person' => false, 'start' => 'Broken? Watch this', 'line' => 'Good as new'],
        'battery-tips' => ['name' => 'Battery tips', 'group' => 'tips', 'about' => 'Say one battery tip in 15 seconds. We do all the editing.',
            'ask' => 'Look at the camera and say', 'say' => 'One battery tip', 'person' => true, 'start' => 'Battery dying fast?', 'line' => 'New battery fitted here'],
        'drone-view' => ['name' => 'Drone view', 'group' => 'trending', 'soon' => true],
    ],
];
