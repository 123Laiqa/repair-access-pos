<?php
// People at our customers: several emails, their POS logins, and who is contacting support. All off until the owner says yes.
return [
    // Several email addresses for each person and each business. The main one stays where it always was (contacts.email, clients.email).
    'emails' => (bool) env('CRM_SEVERAL_EMAILS', false),
    // The POS may send who has a login at each shop. Switch the POS's own RA_CRM_LOGINS_SHOPS on after this one.
    'pos_logins' => (bool) env('CRM_POS_LOGINS', false),
    // "Who is contacting us?" and what may be discussed with them.
    'who' => (bool) env('CRM_SUPPORT_WHO', false),
    // Contact roles that may discuss everything about their own shops.
    'full_roles' => ['owner', 'director'],
    // Managers: "limited" (help with errors, like other employees) or "full" (like the owner, for their own shop).
    'managers' => env('CRM_SUPPORT_MANAGERS', 'limited'),
    // A removed login is forgotten after this many days, unless a person has added something to that contact.
    'keep_removed_days' => 90,
];
