<?php

// The Windows app offered on POS > Desktop tills (owner, 27 Dec 2026): free, no certificate, an early version, with the
// Windows warning explained on the page. The installer itself is not in git: it is put in storage/app/private/desktop by
// hand, and is only offered while that file has exactly this size. To take it off every shop's page, move the file away.
return [
    'file' => 'RepairAccessTill-Setup-0.1.0.exe',
    'version' => '0.1.0',
    'bytes' => 81779760,
    'sha256' => '357c93dbdf21b0e5133d9af9bcdc9db27f13c2d7bc020582738719232693abbd',
];
