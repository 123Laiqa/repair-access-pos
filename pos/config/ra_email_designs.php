<?php

// Customer email designs (30 emails x Classic, Modern, Minimal, Bold). Designs from branch claude/email-template-designs,
// copied unchanged to resources/views/emails/designs/{design}/{key}.blade.php.
return [
    // Settings > Customer emails: pick a design and a colour per email, live preview, test send to your own address.
    'enabled' => (bool) env('RA_EMAIL_DESIGNS', false),
    // Real customer emails use the picked design. Separate switch so live customer emails don't change until approved.
    'sending' => (bool) env('RA_EMAIL_DESIGNS_SENDING', false),
    // Email Management > Templates (the 26-template library): show each template inside the shop's chosen design
    // (header with logo and colour, heading, footer) and add a full-page View. Off until approved.
    'library' => (bool) env('RA_EMAIL_TEMPLATE_DESIGNS', false),
    // Real emails sent from the library (auto-replies) use the design too. Separate switch, off until approved.
    'library_sending' => (bool) env('RA_EMAIL_TEMPLATE_DESIGNS_SENDING', false),
    'default_design' => 'classic',
    'default_color' => '#0F3D6E',
];
