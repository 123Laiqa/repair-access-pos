<?php

/*
 * Repair Agent support chat inside the POS (18 Dec 2026): shop staff chat with the Repair Access support team,
 * answered from Super Admin → Support chats. Off by default: while off, the POS shows no Repair Agent icon and
 * every route 404s. Automated (Ollama) answers are not part of this switch; Dot owns that side.
 */
return [
    'enabled' => (bool) env('RA_SUPPORT_CHAT_ENABLED', false),
    // Instant replies from the approved help guides and the POS's own pages. No AI model is used.
    'instant_answers' => (bool) env('RA_SUPPORT_CHAT_INSTANT', true),
    'agent_name' => 'Repair Agent',
    'max_message_chars' => 2000,
    'messages_per_minute' => 12,
    // A support team member counts as online for this many seconds after their inbox last checked in.
    'presence_seconds' => 180,
    'shop_roles' => ['owner', 'manager', 'cashier', 'technician', 'staff'],
];
