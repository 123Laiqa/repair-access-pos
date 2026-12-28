<?php

// The Windows app offered on POS > Desktop tills (owner, 27 Dec 2026): free, no certificate, an early version, with the
// Windows warning explained on the page. The installer itself is not in git: it is put in storage/app/private/desktop by
// hand, and is only offered while that file has exactly this size. To take it off every shop's page, move the file away.
return [
    'file' => 'RepairAccessTill-Setup-0.1.0.exe',
    'version' => '0.1.0',
    'bytes' => 81836343,
    'sha256' => '9f98675c56cfcaa4d25a44728cdf4479ac39944a33cc4b6af70a8401dc008c63',
    // The newer version, offered only to the shops in RA_COMPUTER_SHOPS while the owner tries it. Every other shop keeps the file above.
    'next' => [
        'file' => 'RepairAccessTill-Setup-0.2.0.exe',
        'version' => '0.2.0',
        'bytes' => 121589177,
        'sha256' => 'cdc34d3116e735d47be52aa17c22759ed6a67bbfaa6239659739f3555d6da20a',
    ],
];
