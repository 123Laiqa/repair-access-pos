<?php
// Read-only: does the CRM reach the mail server through the POS? Asks for a mailbox that doesn't exist, so nothing can change. Usage: mail-check.php <crm folder>
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$say = App\Services\StaffMailbox::password('check'.bin2hex(random_bytes(6)), 'Aa1!'.bin2hex(random_bytes(12)), 'Release check');
echo 'answer: '.$say."\n".($say === 'There is no such mailbox yet.' ? "STAFFMAIL=works\n" : "STAFFMAIL=no\n");
if ($say !== 'There is no such mailbox yet.') { // why: the answer's number and first words, never a key
    $i = App\Models\PosInstallation::where('active', true)->whereNotNull('base_url')->where('base_url', '!=', '')->orderBy('id')->first(); if (!$i) exit("no active POS\n");
    $p = '/api/v1/staff-mailboxes/password'; $b = json_encode(['name' => 'checkcheckcheck', 'password' => 'Aa1!aaaaaaaaaaaaaaaa', 'by' => 'Release check']); $t = (string) time();
    $r = Illuminate\Support\Facades\Http::timeout(40)->withoutRedirecting()->withHeaders(['X-RA-Installation' => $i->key, 'X-RA-Timestamp' => $t, 'Accept' => 'application/json', 'X-RA-Signature' => hash_hmac('sha256', "$t\nPOST\n$p\n".hash('sha256', $b), $i->shared_secret)])->withBody($b, 'application/json')->post(rtrim($i->base_url, '/').$p);
    echo 'POS '.parse_url($i->base_url, PHP_URL_HOST).' answered '.$r->status().': '.mb_substr(strip_tags($r->body()), 0, 160).' '.$r->header('Location')."\n";
}
