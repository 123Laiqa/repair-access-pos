<?php

// The new Repair Agent chat (owner approved the design, 24 Dec 2026). Shops are named here: "3,24", or "all". 0 is off,
// and those shops keep the support chat window they have.
return [
    // The "Find a page" box in AI view (owner, 31 Dec): shop numbers, "all", or 0 for no shop.
    'find_shops' => (string) env('RA_AI_VIEW_FIND_SHOPS', '0'),
    'shops' => (string) env('RA_AGENT_CHAT_SHOPS', '0'),
    'day_messages' => 150,        // for a shop without a Repair Agent plan
    'staff_messages' => 20,       // each employee, until the owner sets a number
    'file_minutes' => 30,         // how long a checked stock file can still be loaded
];
