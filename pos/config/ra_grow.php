<?php

/*
 * Six ideas from the owner's call (27 Dec 2026). Each has its own switch: shop numbers with commas, "all", or 0 for off.
 * Nothing here charges anyone, sends a message, or posts anywhere.
 */
return [
    'tips' => (string) env('RA_TIPS_SHOPS', '0'),              // our daily tip and the monthly Google summary
    'academy' => (string) env('RA_ACADEMY_SHOPS', '0'),        // Eva's academy
    'domain' => (string) env('RA_DOMAIN_ASK_SHOPS', '0'),      // choose your own domain, reminded at sign-in
    'trade' => (string) env('RA_TRADE_JOIN_SHOPS', '0'),       // trade button on the shop's website and the sign-up form
    'videos' => (string) env('RA_VIDEO_STORE_SHOPS', '0'),     // shared video store
    'seo' => (string) env('RA_SEO_WORK_SHOPS', '0'),           // automatic SEO work, for shops given a level in Super Admin
];
