<?php

return [
    // Words in the Terms and the Privacy policy about recording who has a login at each shop and their access level (draft, 31 Dec 2026).
    // Off until the owner has read them. A solicitor should check them first. Super Admin can read them in place at /terms?draft=1 and /privacy?draft=1.
    'support_access' => (bool) env('RA_LEGAL_SUPPORT_ACCESS', false),
    // The "Last updated" day those pages show once the words are on, as 2027-01-15.
    'support_access_updated' => (string) env('RA_LEGAL_SUPPORT_ACCESS_DATE', ''),
];
