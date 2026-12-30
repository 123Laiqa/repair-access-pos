<?php
// Read-only: does the CRM reach the mail server through the POS? Asks for a mailbox that doesn't exist, so nothing can change. Usage: mail-check.php <crm folder>
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$say = App\Services\StaffMailbox::password('check'.bin2hex(random_bytes(6)), 'Aa1!'.bin2hex(random_bytes(12)), 'Release check');
echo 'answer: '.$say."\n".($say === 'There is no such mailbox yet.' ? "STAFFMAIL=works\n" : "STAFFMAIL=no\n");
