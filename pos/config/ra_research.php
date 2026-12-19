<?php

/*
 * Super Admin research tools (19 Dec, Taswar). Official platform tools only, never scraping:
 *  - Meta: Ad Library API (competitors' current ads), Instagram hashtag search and business discovery
 *    (public business accounts), through each admin's own Facebook login.
 *  - TikTok: Commercial Content API (ad library; needs TikTok's research approval) and links to Creative Center.
 * The app keys (Meta app, TikTok app) are entered in Super Admin. Off by default: every route 404s while off.
 */
return [
    'enabled' => (bool) env('RA_RESEARCH_TOOLS', false),
    'graph' => 'https://graph.facebook.com/v21.0',
    'facebook_dialog' => 'https://www.facebook.com/v21.0/dialog/oauth',
    'meta_scopes' => 'pages_show_list,instagram_basic,business_management',
    'tiktok_api' => 'https://open.tiktokapis.com',
    'creative_center' => 'https://ads.tiktok.com/business/creativecenter/inspiration/topads/pc/en',
    'meta_ad_library_site' => 'https://www.facebook.com/ads/library/',
    'max_results' => 25,
];
