<?php
// Read-only: why a shop's POS address does or doesn't open. Domains come from ~/ra-release-control/pos-address-domains, one a line.
// Prints DNS answers, the hosting account's domain type and folder, our own record, and what a visitor gets. No logins, no customers.
// Usage: php pos-address-check.php /path/to/app /path/to/domains
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

function names(string $host, string $server, int $type = 1): string
{
    $s = @fsockopen('udp://'.$server, 53, $e, $m, 5);
    if (!$s) return 'no answer';
    stream_set_timeout($s, 5);
    $id = random_bytes(2);
    fwrite($s, $id."\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00".implode('', array_map(fn ($p) => chr(strlen($p)).$p, explode('.', $host)))."\x00".pack('nn', $type, 1));
    $r = (string) fread($s, 1500); fclose($s);
    if (strlen($r) < 12 || !str_starts_with($r, $id)) return 'no answer';
    $code = ord($r[3]) & 15; $n = unpack('n', substr($r, 6, 2))[1];
    if ($code) return [2 => 'server error', 3 => 'no such name', 5 => 'refused'][$code] ?? "error $code";
    return $n ? implode('.', unpack('C4', substr($r, -4)))." ($n)" : 'name known, no address';
}
function visit(string $url, ?string $ip = null): string
{
    $c = curl_init($url); $h = parse_url($url, PHP_URL_HOST);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4] + ($ip ? [CURLOPT_RESOLVE => ["$h:443:$ip", "$h:80:$ip"]] : []));
    $b = curl_exec($c); $e = curl_error($c); $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE); $to = curl_getinfo($c, CURLINFO_EFFECTIVE_URL); curl_close($c);
    preg_match('/<title>(.*?)<\/title>/si', (string) $b, $t);
    return $b === false ? 'no: '.mb_substr($e, 0, 160) : "$code, titled \"".trim($t[1] ?? '').'", at '.strtok($to, '?');
}
$cp = app(App\Services\Hosting\RaHostingAutoSetup::class)->driver(); $T = App\Services\RaFrontendSites::TABLE;
foreach (array_filter(array_map('trim', file($argv[2]))) as $d) {
    if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) continue;
    echo "== $d\n";
    $ns = array_column(@dns_get_record($d, DNS_NS) ?: [], 'target'); $a = array_column(@dns_get_record($d, DNS_A) ?: [], 'ip');
    echo 'names kept at: '.(implode(', ', $ns) ?: 'not known').'; main site at: '.implode(', ', $a)."\n";
    foreach (array_slice($ns, 0, 4) as $n) echo "  $n: $d ".names($d, $n).", pos.$d ".names("pos.$d", $n)."\n";
    foreach (['8.8.8.8', '1.1.1.1'] as $n) echo "  public $n: pos.$d ".names("pos.$d", $n)."\n";
    try {
        $f = $cp->findDomain($d); echo 'hosting accounts of ours with it: '.count($f)."\n";
        foreach ($f as $x) {
            echo "  account {$x['user']}, {$x['type']}, suspended ".($x['suspended'] ? 'yes' : 'no').', main folder '.$x['docroot']."\n";
            $subs = $cp->subdomains($x['user']); echo '  addresses there: '.implode(', ', array_filter(array_keys($subs), fn ($h) => str_ends_with($h, ".$d")) ?: ['none'])."\n";
            if ($dir = $subs["pos.$d"] ?? null) { $files = $cp->listFiles($x['user'], ltrim(substr($dir, strlen('/home/'.$x['user'])), '/')); echo "  pos folder $dir: ".($files === null ? 'not readable' : implode(' ', array_slice($files, 0, 20)))."\n"; }
        }
    } catch (Throwable $e) { echo 'hosting: '.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 200)."\n"; }
    foreach (DB::table("$T as f")->leftJoin('ra_shops as s', 's.id', '=', 'f.ra_shop_id')->where(fn ($q) => $q->where('f.host', $d)->orWhere('f.host', 'like', "%.$d"))->get(['f.*', 's.name', 's.status as shop']) as $x) echo "our record: {$x->host} -> shop {$x->ra_shop_id} {$x->name} ({$x->shop}), {$x->status}, made {$x->created_at}, last used ".($x->last_seen_at ?? 'never')."\n";
    echo "visitor, main: ".visit("https://$d/")."\nvisitor, pos: ".visit("https://pos.$d/login")."\n";
    foreach (array_unique([...$a, gethostbyname((string) gethostname())]) as $ip) echo "pos asked straight at $ip: ".visit("https://pos.$d/login", $ip)."\n";
}
echo "\n== every active POS address of ours\n";
foreach (DB::table($T)->where('status', 'active')->orderBy('ra_shop_id')->get(['host', 'ra_shop_id', 'last_seen_at']) as $x) echo "shop {$x->ra_shop_id} {$x->host}: ".(implode(',', array_column(@dns_get_record($x->host, DNS_A) ?: [], 'ip')) ?: 'NO ADDRESS').', last used '.($x->last_seen_at ?? 'never')."\n";
