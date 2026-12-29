<?php
// Read-only: how one shop website's pages are put together. File: "domain" then folders or files to show, one a line (relative to the site's folder).
// Shows only .blade.php, .html, .xml, .txt, .htaccess and routes files; never .env or config. Usage: php site-seo-look.php app file
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$in = array_values(array_filter(array_map('trim', file($argv[2])))); $d = array_shift($in);
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $uapi = new ReflectionMethod($cp, 'uapi'); $f = $cp->findDomain($d); if (count($f) !== 1) exit(count($f)." accounts\n");
$u = $f[0]['user']; $root = ltrim(substr($f[0]['docroot'], strlen("/home/$u")), '/'); echo "account $u, {$f[0]['type']}, folder $root\n";
foreach ($in ?: ['.'] as $p) {
    if (str_contains($p, '..')) continue; $full = str_starts_with($p, '~') ? ltrim(substr($p, 1), '/') : ($p === '.' ? $root : "$root/$p");
    try {
        if (preg_match('/(\.blade\.php|\.html|\.xml|\.txt|\.htaccess|routes\/[\w-]+\.php|Controller\.php)$/', $full)) { echo "=== $full\n".$cp->readFile($u, dirname($full), basename($full))."\n"; continue; }
        echo "--- $full\n"; foreach ((array) $uapi->invoke($cp, $u, 'Fileman', 'list_files', ['dir' => $full, 'show_hidden' => 1, 'include_mime' => 0]) as $x) echo '  '.$x['file'].($x['type'] === 'dir' ? '/' : ' '.(int) $x['size']).' '.gmdate('Y-m-d', (int) $x['mtime'])."\n";
    } catch (Throwable $e) { echo "$full: ".mb_substr($e->getMessage(), 0, 120)."\n"; }
}
