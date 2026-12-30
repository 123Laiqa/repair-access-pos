<?php
// Makes staff mailboxes on our own domain. Each password goes only to a private folder outside every website; never printed. Sends nothing.
// Usage: mailboxes.php <POS app> <domain> <private folder> <private json with {"mailboxes": [...]}>
if (PHP_SAPI !== 'cli' || count($argv) !== 5) exit("usage\n");
[, $app, $d, $dir, $file] = $argv;
require $app.'/vendor/autoload.php';
(require $app.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$stop = function (string $why) { echo "STOPPED: $why\n"; exit(1); };
umask(0077);
$boxes = (json_decode((string) @file_get_contents($file), true) ?: [])['mailboxes'] ?? [];
if (!$boxes) $stop('no mailbox names set');
$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
$f = $cp->findDomain($d);
if (count($f) !== 1 || $f[0]['suspended'] || $f[0]['main_domain'] !== $d) $stop('the hosting account is not the one expected');
if (!is_dir($dir) && !mkdir($dir, 0700)) $stop('private folder not made');
chmod($dir, 0700);
foreach ($boxes as $box) {
    if (!is_string($box) || !preg_match('/^[a-z][a-z0-9.]{1,30}$/', $box)) $stop('a mailbox name is not allowed');
    if (in_array("$box@$d", $cp->mailboxes($f[0]['user'], $d), true)) { echo "already there, left alone: $box@$d\n"; continue; }
    if (is_file("$dir/$box")) $stop("a password for $box is already kept but the mailbox is missing");
    $pass = App\Services\BusinessEmail\WhmMailboxProvisioner::password();
    if (file_put_contents("$dir/$box", $pass) !== strlen($pass)) $stop('password not kept; mailbox not made');
    chmod("$dir/$box", 0600);
    try { $cp->addMailbox($f[0]['user'], $box, $d, $pass, 1024); } catch (Throwable $e) { $stop('mailbox: '.str_replace($pass, '***', mb_substr($e->getMessage(), 0, 200))); }
    if (!in_array("$box@$d", $cp->mailboxes($f[0]['user'], $d), true)) $stop("$box does not show after making it");
    echo "mailbox made: $box@$d (1 GB)\n";
}
echo "MAILBOXES=ok\n";
