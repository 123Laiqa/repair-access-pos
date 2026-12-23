<?php
// Proves the hosting calls "Go live" relies on (copy, read back, overwrite, remove) in a new, empty folder of our OWN account.
// Never opens another account's files. Usage: php golive-probe.php /path/to/app <account>
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$cp = app(App\Services\Hosting\WhmHostingDriver::class);
$u = $argv[2]; $d = 'ra-backups/golive-probe-'.date('YmdHis'); $bad = 0;
$is = function (string $what, bool $ok) use (&$bad) { echo ($ok ? 'ok   ' : 'BAD  ').$what."\n"; $bad += $ok ? 0 : 1; };
try {
    $cp->ensureDir($u, "$d/site/site-assets"); $cp->ensureDir($u, "$d/copy");
    $old = "old rules\n# £ test\n"; $new = "new rules\n";
    $cp->writeFile($u, "$d/site", '.htaccess', $old);
    $is('hidden file is listed', in_array('.htaccess', $cp->listFiles($u, "$d/site") ?? [], true));
    $cp->copy($u, "$d/site/.htaccess", "$d/copy");
    $is('copy reads back the same', $cp->readFile($u, "$d/copy", '.htaccess') === $old);
    $cp->writeFile($u, "$d/site", '.htaccess', $new);
    $is('file is replaced', $cp->readFile($u, "$d/site", '.htaccess') === $new);
    $cp->copy($u, "$d/copy/.htaccess", "$d/site");
    $byCopy = $cp->readFile($u, "$d/site", '.htaccess') === $old;
    if (!$byCopy) $cp->writeFile($u, "$d/site", '.htaccess', $old);
    $is('old file is put back ('.($byCopy ? 'by copy' : 'by rewriting it').')', $cp->readFile($u, "$d/site", '.htaccess') === $old);
    $cp->writeFile($u, "$d/site/site-assets", 'custom.css', 'x');
    $cp->removeOwnFile($u, "$d/site/site-assets", 'custom.css');
    $is('added file is removed', !in_array('custom.css', $cp->listFiles($u, "$d/site/site-assets") ?? [], true));
    $is('missing folder is understood', $cp->listFiles($u, "$d/none") === null);
} catch (Throwable $e) { $is('stopped: '.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 200), false); }
echo $bad ? "PROBE=FAIL\n" : "PROBE=ok\n";
