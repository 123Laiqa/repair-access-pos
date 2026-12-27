<?php

// The Windows app offered on POS > Desktop tills (owner, 27 Dec 2026): free, no certificate, an early version, with the
// Windows warning explained on the page. The installer itself is not in git: it is put in storage/app/private/desktop by
// hand, and is only offered while that file has exactly this size. To take it off every shop's page, move the file away.
return [
    'file' => 'RepairAccessTill-Setup-0.1.0.exe',
    'version' => '0.1.0',
    'bytes' => 81836343,
    'sha256' => '9f98675c56cfcaa4d25a44728cdf4479ac39944a33cc4b6af70a8401dc008c63',
];
