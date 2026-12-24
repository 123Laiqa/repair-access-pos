<?php

// Repair Agent Pro: the owner's own assistant app (owner, 22 Dec 2026). Off by default.
return [
    'enabled' => (bool) env('RA_AGENT_PRO', false),
    // Paid AI companies stay off until the owner says yes, whatever is ticked in Super Admin. Without them the agent
    // still answers POS questions, reads the shop's figures, changes switches after a Yes and takes requests for our team.
    'paid_ai' => (bool) env('RA_AGENT_PRO_PAID_AI', false),
    // Talk to Eva, the voice test: shop numbers that see it, separated by commas. Blank means nobody.
    'voice_shops' => (string) env('RA_AGENT_PRO_VOICE_SHOPS', ''),
    'voice_model' => 'gemini-live-1',
    'voice_name' => 'Kore',
    'voice_call_seconds' => 300,
    'voice_day_minutes' => 30,
    'undo_hours' => 24,
    'proposal_minutes' => 15,
];
