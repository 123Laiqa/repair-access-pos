<?php

// Two free helpers for a shop's website (owner, 26 Dec 2026): Google's speed check, and telling Bing and other search engines
// when a page or price changes (IndexNow; Google doesn't take part in it).
return [
    // Shop ids, 'all' or '0' (off).
    'shops' => (string) env('RA_WEBSITE_CHECKS_SHOPS', '0'),
    'speed_url' => 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed',
    'news_url' => 'https://api.indexnow.org/indexnow',
    'day_most' => 10, // speed checks a shop can ask for in a day
];
