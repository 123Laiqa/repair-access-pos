<?php

// Marketing Studio (competitor gaps batch 2, 15 Dec 2026): Google Ads stats on the POS, AI banners and videos
// resold from Super Admin, and posting to Facebook, Instagram, TikTok and Google Business Profile.
// Every switch is off by default. Providers default to "fake": they never call an outside service or spend money.
// API versions below must be checked against each platform's current docs before a live switch-on.
return [
    'enabled' => (bool) env('RA_MARKETING_ENABLED', false),

    // Owner's list, 18 Dec 2026. Each is off by default and only shows while Marketing Studio itself is on.
    // The 16 marketing screens (approved 25 Dec 2026): "24", "3,24" or "all"; 0 is off. They show saved figures only and
    // start nothing by themselves: no ads, no posts, no messages.
    'screens' => env('RA_MARKETING_SCREENS_SHOPS', '0'),
    // Channel cards: Facebook, Instagram, TikTok and Google Business Profile each as a card with a Connect button.
    'channel_cards' => (bool) env('RA_MARKETING_CHANNEL_CARDS', false),
    // Marketing plans: the shop picks a plan before marketing starts. Prices are set in Super Admin; no card is charged here.
    'plans' => (bool) env('RA_MARKETING_PLANS_ENABLED', false),
    // Studio chat: a chat window with sample prompts. Until the shop is on a plan every reply asks them to subscribe.
    'studio_chat' => (bool) env('RA_MARKETING_STUDIO_CHAT', false),
    // Google Ads sample window (approved design, 18 Dec 2026): calls and "Get directions" taps from ads, sample rows only.
    // It never calls Google, and "Mark as visited" saves nothing yet.
    'google_ads_sample' => (bool) env('RA_MARKETING_GOOGLE_ADS_SAMPLE', false),

    'google_ads' => [
        'enabled' => (bool) env('RA_GOOGLE_ADS_ENABLED', false),
        'verified_shop_links' => (bool) env('RA_GOOGLE_ADS_VERIFIED_SHOP_LINKS', false),
        'verified_shop_links_shops' => env('RA_GOOGLE_ADS_VERIFIED_SHOP_LINKS_SHOPS', '0'),
        'call_dashboard' => (bool) env('RA_GOOGLE_ADS_CALL_DASHBOARD', false),
        'provider' => env('RA_GOOGLE_ADS_PROVIDER', 'fake'), // fake | google
        'developer_token' => env('RA_GOOGLE_ADS_DEVELOPER_TOKEN'),
        'client_id' => env('RA_GOOGLE_ADS_CLIENT_ID'),
        'client_secret' => env('RA_GOOGLE_ADS_CLIENT_SECRET'),
        'login_customer_id' => env('RA_GOOGLE_ADS_LOGIN_CUSTOMER_ID'),
        'api_version' => env('RA_GOOGLE_ADS_API_VERSION', 'v25'),
        'days_back' => 30,
        // Campaign maker: drafts in the POS, created at Google (paused) only when the owner approves. Off by default.
        'campaigns' => (bool) env('RA_GOOGLE_ADS_CAMPAIGNS', false),
        'max_daily_pence' => 10000,
    ],

    'social' => [
        'enabled' => (bool) env('RA_SOCIAL_POSTING_ENABLED', false),
        'meta_provider' => env('RA_META_PROVIDER', 'fake'), // fake | meta
        'meta_app_id' => env('RA_META_APP_ID'),
        'meta_app_secret' => env('RA_META_APP_SECRET'),
        'meta_graph_version' => env('RA_META_GRAPH_VERSION', 'v21.0'),
        'tiktok_provider' => env('RA_TIKTOK_PROVIDER', 'fake'), // fake | tiktok
        'tiktok_client_key' => env('RA_TIKTOK_CLIENT_KEY'),
        'tiktok_client_secret' => env('RA_TIKTOK_CLIENT_SECRET'),
    ],

    'design' => [
        'enabled' => (bool) env('RA_AI_DESIGN_ENABLED', false),
        // Keys belong to the Super Admin (Repair Access) account. Shops never see them.
        'openai_key' => env('RA_OPENAI_API_KEY'),
        'openai_image_model' => env('RA_OPENAI_IMAGE_MODEL', 'gpt-image-1'),
        'anthropic_key' => env('RA_ANTHROPIC_API_KEY'),
        'anthropic_model' => env('RA_ANTHROPIC_MODEL', 'claude-sonnet-5-5'),
        'higgsfield_key' => env('RA_HIGGSFIELD_API_KEY'),
        'higgsfield_secret' => env('RA_HIGGSFIELD_API_SECRET'),
        // Confirm both against Higgsfield's API docs once an account exists.
        'higgsfield_base_url' => env('RA_HIGGSFIELD_BASE_URL', 'https://platform.higgsfield.ai'),
        'higgsfield_video_path' => env('RA_HIGGSFIELD_VIDEO_PATH', '/v1/image2video/dop'),
        'timeout' => 60,
    ],
    // Business Listings (item 9 of the 17 Dec brief): a checklist of directories, with links the owner opens themselves.
    'listings' => [
        'enabled' => (bool) env('RA_BUSINESS_LISTINGS', false),
    ],
];
