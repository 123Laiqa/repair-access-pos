<?php
// Read-only: every shop's test website address, whether it opens, and any other test folder on its hosting. Usage: php test-sites-look.php /path/to/app
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $end = time() + 85;
$get = function (string $h) { $c = curl_init("https://$h/"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => true]); $b = (string) curl_exec($c); preg_match('~<title>(.*?)</title>~is', $b, $t); return (curl_getinfo($c, CURLINFO_HTTP_CODE) ?: 'no answer').' "'.mb_substr(trim(html_entity_decode($t[1] ?? '')), 0, 50).'"'; };
foreach (DB::table('ra_frontend_sites as f')->join('ra_shops as s', 's.id', '=', 'f.ra_shop_id')->where('f.host', 'like', 'testweb.%')->orderBy('s.id')->get(['s.id', 's.name', 'f.host', 'f.status']) as $r) {
    if (time() > $end) { echo "(out of time)\n"; break; }
    $d = substr($r->host, 8); $dns = gethostbynamel($r->host) ?: []; echo "$r->id $r->name | $r->host $r->status, ".($dns ? $get($r->host) : 'no web record');
    try {
        $f = $cp->findDomain($d);
        foreach ($f ? $cp->subdomains($f[0]['user']) : [] as $h => $dir) if (preg_match('~^(test|testing|testweb|demo|new|staging)[a-z0-9]*\.'.preg_quote($d, '~').'$~', $h)) {
            $home = '/home/'.$f[0]['user'].'/'; $l = str_starts_with($dir, $home) ? ($cp->listFiles($f[0]['user'], substr($dir, strlen($home))) ?? []) : []; $l = array_values(array_diff($l, ['.well-known', 'cgi-bin', '.htaccess', 'error_log', '.ftpquota']));
            if ($h !== $r->host || !in_array('ra-config.php', $l, true)) echo "\n     $h: ".($l ? count($l).' items: '.implode(' ', array_slice($l, 0, 8)) : 'empty').($h !== $r->host && gethostbynamel($h) ? ' | '.$get($h) : '');
            else echo ', our files in place';
        }
        if (!$f) echo ', not on our hosting';
    } catch (Throwable) { echo ', hosting not read'; }
    echo "\n";
}
