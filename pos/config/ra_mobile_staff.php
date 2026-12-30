<?php

// 0110 staff mobile apps: server foundation (sign-in, context switcher, revocation). Off by default.
return [
    'enabled' => (bool) env('RA_MOBILE_STAFF_API_ENABLED', false),
    // A phone sign-in always needs the authenticator code, whatever the role (stricter than the web,
    // where only owners and managers must use it). Staff without one set it up on the web first.
    'require_mfa_all_roles' => true,
    'challenge_minutes' => 5,
    'challenge_attempts' => 5,
    'idle_days' => 14,      // a phone unused this long must sign in again
    'absolute_days' => 60,  // and every phone signs in again after this
    // 26 Dec: the full app (approved front end). Adds the shop's kind and layout, and the Old dashboard's orders, approvals,
    // customers, tickets and prices, for shops that have that dashboard. Off by default. Its changes also need RA_SPT_WRITES_ENABLED.
    'full_app' => (bool) env('RA_MOBILE_FULL_APP', false),
    // While true, the phone's dashboard opens only on the made-up practice copy (RA_SPT_SAMPLE_SHOP_IDS). A shop with a real one keeps today's app.
    'full_app_practice_only' => (bool) env('RA_MOBILE_FULL_APP_PRACTICE_ONLY', true),
    // Shops whose own dashboard opens on the phone to look at only (owner, 26 Dec 2026): ids, or '0' for none. Every change from a phone signed
    // in to one of these shops is refused, whatever RA_SPT_WRITES_ENABLED says; the POS on the web is not affected.
    'read_only_shops' => (string) env('RA_MOBILE_READ_ONLY_SHOPS', '0'),
    // Shops whose owner and managers get the approved everyday view, the POS's own pages and Eva inside the phone app (owner, 26 Dec 2026): ids, 'all' or '0'.
    'app_pages_shops' => (string) env('RA_MOBILE_APP_PAGES_SHOPS', '0'),
    // Eva and her typed chat inside the phone app (owner, 30 Dec 2026: the first public version is without her). While false the app has no Eva
    // button, AI view or pages about her, and refuses their addresses. The POS on the web is not affected.
    'app_eva' => (bool) env('RA_MOBILE_APP_EVA', false),
    // Eva in the Android app, only in versions built with her (owner, 30 Dec 2026): shop ids, 'all' or '0'. Such a version says so on every request
    // (RaMobileStaff::WITH_EVA). Version 1.1.0 (build 60), which is public without a microphone, never says it and stays exactly as it was.
    'android_eva_shops' => (string) env('RA_MOBILE_ANDROID_EVA_SHOPS', '0'),
    // Eva in the private iPhone test app only (owner, 30 Dec 2026): shop ids, 'all' or '0'. Off until the owner says Google's paid plan is topped up.
    // Only a phone that signed in from that build counts (RaMobileStaff::IPHONE_TEST). Android and any other iPhone build follow app_eva above.
    'iphone_test_eva_shops' => (string) env('RA_MOBILE_IPHONE_TEST_EVA_SHOPS', '0'),
    // Shops whose owner and managers get the phone trader's view in the app (owner, 30 Dec 2026): ids, 'all' or '0'. Off by default. It also needs the
    // shop's phone pages on the web (RA_PHONE_TRADE_SHOPS) and the app's pages (RA_MOBILE_APP_PAGES_SHOPS). Every other shop keeps its own view.
    'trade_shops' => (string) env('RA_MOBILE_TRADE_SHOPS', '0'),
    // One-go list 5 (19 Dec): the admin phone app. Both off by default.
    // RA_MOBILE_PUSH: push notifications (new repair, low stock, trade order) through Expo's push service.
    // RA_MOBILE_OFFLINE_SALES: cash sales taken while the phone was offline are synced to the till when back online.
    'push' => (bool) env('RA_MOBILE_PUSH', false),
    'offline_sales' => (bool) env('RA_MOBILE_OFFLINE_SALES', false),
    // The phone-app part of the public privacy policy, needed for the app stores. Shown once the owner has approved the wording.
    'privacy_section' => (bool) env('RA_PRIVACY_PHONE_APP', false),
    'low_stock_at' => 1,
    'offline_max_age_hours' => 72,
    // 19 Dec call: Bluetooth receipt and label printing, and the cash drawer, in the phone app (Android and iPhone).
    'printing' => (bool) env('RA_MOBILE_PRINTING', false),
    // 19 Dec call: card readers (Stripe Bluetooth readers) and Tap to Pay in the phone app, on the shop's own
    // Stripe account. Also needs RA_STRIPE_TERMINAL. Takes real card payments, so it stays off until the owner's yes.
    'card_payments' => (bool) env('RA_MOBILE_CARD_PAYMENTS', false),
];
