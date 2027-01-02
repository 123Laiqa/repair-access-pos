<?php

// Typing to the Repair Agent works the POS the way a call with Eva does (owner, 30 Dec 2026). Shops are named here: "3,24", or "all".
// Blank means nobody, and the chat then matches words as before. It also needs Eva's hands (RA_EVA_HANDS_SHOPS) and the Google key.
return [
    'shops' => (string) env('RA_AGENT_TYPED_SHOPS', ''),
    // The limited trial, for shops without a Repair Agent plan: "24", or "all". Blank means nobody. Shops named above keep full use.
    'trial_shops' => (string) env('RA_AGENT_TYPED_TRIAL_SHOPS', ''),
    'trial_messages' => (int) env('RA_AGENT_TYPED_TRIAL_MESSAGES', 10), // a day, for the whole shop
    'trial_days' => (int) env('RA_AGENT_TYPED_TRIAL_DAYS', 14),         // from the shop's first typed message or call
    // Eva calls and push to talk together, over the whole trial. It replaces the daily test minutes in trial shops, except those with their own or longer minutes.
    'trial_eva_minutes' => (int) env('RA_AGENT_TYPED_TRIAL_EVA_MINUTES', 10),
    // One shop's own two weeks instead: "shop:login:20:30:10:10" is 20 messages and 30 minutes a day in week 1, then 10 and 10 in week 2. More with commas.
    // The minutes are for live calls and for push to talk each. Both weeks start the first time that login signs in, in the browser or the app. Blank means nobody.
    'trial_own' => (string) env('RA_EVA_SHOP_TRIAL', ''),
    'trial_own_before' => 10,   // messages a day until then; the minutes are week 1's
    // Eva shows the old dashboard's sections as tables in her own chat instead of opening pages, reads prices out and changes them (RaAgentTables).
    // Typed and spoken, on phone and computer, for shops that have an old dashboard. Blank or 0 means nobody.
    'tables_shops' => (string) env('RA_EVA_TABLES_SHOPS', ''),
    'model' => (string) env('RA_AGENT_TYPED_MODEL', 'gemini-3.5-flash-lite'),
    'thinking' => 'low',
    // Pence for a million words-pieces (tokens), so the shop's monthly cap counts typing too. Google's prices on 30 Dec 2026: $0.30 in, $0.03 repeated, $2.50 out.
    'pence_in' => (float) env('RA_AGENT_TYPED_PENCE_IN', 24),
    'pence_cached' => (float) env('RA_AGENT_TYPED_PENCE_CACHED', 2.4),
    'pence_out' => (float) env('RA_AGENT_TYPED_PENCE_OUT', 198),
    'steps' => 14,       // questions to Google for one typed message, at most
    'history' => 14,     // earlier messages of the chat it is told about
    'seconds' => 25,     // how long to wait for Google
    'job_minutes' => 30, // how long a card can still be tapped
];
