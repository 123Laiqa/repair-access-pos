<?php

// Repair Agent Pro: the owner's own assistant app (owner, 22 Dec 2026). Off by default.
return [
    'enabled' => (bool) env('RA_AGENT_PRO', false),
    // Paid AI companies stay off until the owner says yes, whatever is ticked in Super Admin. Without them the agent
    // still answers POS questions, reads the shop's figures, changes switches after a Yes and takes requests for our team.
    'paid_ai' => (bool) env('RA_AGENT_PRO_PAID_AI', false),
    // Talk to Eva, the voice test: shop numbers that see it, separated by commas, or "all". Blank means nobody.
    'voice_shops' => (string) env('RA_AGENT_PRO_VOICE_SHOPS', ''),
    'eva_training' => (bool) env('RA_EVA_TRAINING', false), // the owner teaches Eva from the CRM; lessons reach shops only when they say so
    'training_day_minutes' => 30,
    'voice_model' => 'gemini-live-1',
    'voice_name' => 'Kore',
    'voice_call_seconds' => 300,
    // While the owner tests Eva, every shop has the same small daily limit whatever its plan says (owner, 26 Dec 2026).
    // Off: a shop with a plan gets its plan's minutes again.
    'voice_testing' => (bool) env('RA_EVA_TEST_LIMITS', true),
    'voice_long_shops' => (string) env('RA_AGENT_PRO_VOICE_LONG_SHOPS', '23,24'), // these have the longer daily limits below
    'voice_test_minutes' => 10, // every other shop, a day, for live calls and for push to talk each
    'voice_day_minutes' => 30,
    // One shop's own minutes a day, instead of the two above: "44:200", more with commas. For live calls and for push to talk each.
    'voice_shop_minutes' => (string) env('RA_EVA_SHOP_MINUTES', ''),
    'ptt_press_seconds' => 60,
    'ptt_talk_seconds' => 600, // one connection stays open this long at most
    'ptt_day_minutes' => 30,
    'undo_hours' => 24,
    'proposal_minutes' => 15,
];
