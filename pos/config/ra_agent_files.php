<?php

// Any Excel or CSV file in the typed Repair Agent chat (owner, 30 Dec 2026: "Yes, any Excel file"). Shops are named here: "3,24", or "all".
// Blank means nobody, and the chat then takes only the stock template, as before.
return [
    'shops' => (string) env('RA_AGENT_FILES_SHOPS', ''),
    'rows' => (int) env('RA_AGENT_FILES_ROWS', 2000), // rows with something in them, all sheets together
    'columns' => 40,
    'sheets' => 10,
    'minutes' => 120,    // how long a file is held, encrypted, for its card and for questions about it
    'load' => 250,       // rows saved in one go; the one tap carries on until all are in
    'show_rows' => 40,   // rows one look brings back, at most
    'sample' => 10,      // first rows of each sheet the AI sees to tell which column is which

    // Who works out which column is which: "eva" (Google, the model the typed chat uses already) or "claude".
    'reader' => (string) env('RA_AGENT_FILES_READER', 'eva'),
    // Claude is a paid service of its own. It stays off until the owner decides: it needs this switch, the reader above and a key in Super Admin, Accounts.
    'claude' => (bool) env('RA_AGENT_FILES_CLAUDE', false),
    'claude_model' => (string) env('RA_AGENT_FILES_CLAUDE_MODEL', 'claude-opus-5-6'),
    // Pence for a million tokens. Anthropic's price on 30 Dec 2026: $4 in, $20 out.
    'claude_pence_in' => (float) env('RA_AGENT_FILES_CLAUDE_PENCE_IN', 320),
    'claude_pence_out' => (float) env('RA_AGENT_FILES_CLAUDE_PENCE_OUT', 1600),
];
