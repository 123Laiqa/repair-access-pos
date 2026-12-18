<?php

// 18 Dec build list item 8: invite buttons, referral credit and the shop wallet on Stripe Connect.
// Everything is off until the owner says go live. Keep it free stays on: nothing here charges a shop.
return [
    // Header "Invite" button, the left-menu message and the See more page.
    'invites_enabled' => (bool) env('RA_INVITE_BUTTONS', false),
    // Wallet page, Stripe Connect sign-up for shops and the trade order payment step.
    'wallet_enabled' => (bool) env('RA_WALLET_ENABLED', false),
    // fake: sample mode, nothing leaves the server (refused on production). stripe: the platform's Stripe with Connect.
    'provider' => env('RA_WALLET_PROVIDER', 'fake'),
    // Trade payment commission used when Super Admin has not set a "Trade payment commission" rule (basis points: 100 = 1%).
    'default_commission_bps' => (int) env('RA_WALLET_DEFAULT_COMMISSION_BPS', 100),
    // A referred shop earns its referrer credit once it has been approved for this many months.
    'referral_months' => 1,
];
