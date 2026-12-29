<?php
// Read-only, follows pos-address-check.php: is an address missing from the hosting's own copy of the domain's names, or only from the name servers?
// Usage: php pos-address-zone.php /path/to/app /path/to/domains
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};

$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
$uapi = new ReflectionMethod($cp, 'uapi'); $uapi->setAccessible(true);
$ask = function (string $q, string $host, string $server, int $type): string {
    $s = @fsockopen('udp://'.$server, 53, $e, $m, 3); if (!$s) return '';
    stream_set_timeout($s, 3); $id = random_bytes(2);
    fwrite($s, $id."\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00".implode('', array_map(fn ($p) => chr(strlen($p)).$p, explode('.', $host)))."\x00".pack('nn', $type, 1));
    $r = (string) fread($s, 1500); fclose($s); return str_starts_with($r, $id) ? $r : '';
};
foreach (array_filter(array_map('trim', file($argv[2]))) as $d) {
    if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) continue;
    echo "== $d\n";
    try {
        $f = $cp->findDomain($d); if (count($f) !== 1) { echo count($f)." accounts\n"; continue; }
        $have = [];
        foreach ((array) $uapi->invoke($cp, $f[0]['user'], 'DNS', 'parse_zone', ['zone' => $d]) as $r) {
            if (($r['type'] ?? '') !== 'record') continue;
            $n = rtrim(base64_decode((string) $r['dname_b64']), '.'); $v = array_map('base64_decode', $r['data_b64'] ?? []);
            if ($r['record_type'] === 'SOA') echo 'hosting copy: serial '.($v[2] ?? '?')."\n";
            if (in_array($r['record_type'], ['A', 'CNAME'], true)) $have[$n] = $r['record_type'].' '.($v[0] ?? '');
        }
        echo '  addresses in it: '.implode('; ', array_map(fn ($n) => "$n {$have[$n]}", array_filter(array_keys($have), fn ($n) => preg_match('/^(pos|test|trade)/', $n) || $n === '' || $n === $d)))."\n";
        foreach (['ns1.supercp.com', 'ns3.supercp.com'] as $n) {
            $r = $ask('', $d, $n, 6); $i = strlen($r) - 20;
            echo "  $n: serial ".($i > 12 && ord($r[3] ?? "\1") % 16 === 0 ? (unpack('N', substr($r, 12 + strlen($d) + 2 + 4 + 0 > 0 ? $i : $i, 4))[1] ?? '?') : 'no answer')."\n";
        }
    } catch (Throwable $e) { echo mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 250)."\n"; }
}
echo "== shops called House of Repairs or West End\n";
foreach (DB::table('ra_shops')->where('name', 'like', '%ouse of%')->orWhere('name', 'like', 'West%')->get(['id', 'name', 'status', 'created_at', 'slug']) as $s) {
    echo "shop {$s->id} {$s->name}, {$s->status}, made {$s->created_at}\n";
    foreach (DB::table('ra_branches')->where('ra_shop_id', $s->id)->get() as $b) echo "  branch {$b->id} {$b->name}, postcode in address: ".(preg_match('/[A-Z]{1,2}\d[A-Z\d]? ?\d[A-Z]{2}/i', (string) json_encode($b), $m) ? $m[0] : 'none')."\n";
    foreach (['ra_products', 'ra_repairs', 'ra_sales'] as $t) if (Schema::hasTable($t)) echo "  $t: ".DB::table($t)->where('ra_shop_id', $s->id)->count()."\n";
}
foreach (['houseofrepairs.co.uk', 'houseofrepairs.com'] as $h) { try { foreach ($cp->findDomain($h) as $x) echo "$h: account {$x['user']}, {$x['type']}\n"; } catch (Throwable $e) {} }
