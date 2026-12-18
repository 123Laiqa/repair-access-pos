<?php

// Customer email designs (30 emails x Classic, Modern, Minimal, Bold). Designs from branch claude/email-template-designs,
// copied unchanged to resources/views/emails/designs/{design}/{key}.blade.php.
return [
    // Settings > Customer emails: pick a design and a colour per email, live preview, test send to your own address.
    'enabled' => (bool) env('RA_EMAIL_DESIGNS', false),
    // Real customer emails use the picked design. Separate switch so live customer emails don't change until approved.
    'sending' => (bool) env('RA_EMAIL_DESIGNS_SENDING', false),
    'default_design' => 'classic',
    'default_color' => '#0F3D6E',
];
