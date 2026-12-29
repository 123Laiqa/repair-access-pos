<?php
// Owner asked (29 Dec 2026). Reads ~/ra-release-control/pos-address-fix: one "domain shop-id" a line.
// 1. Connects pos.<domain> to that shop when its folder is empty and nothing of ours or anybody else's is there. 2. Saves the same pos
// address record again with another keep-time, so the hosting sends its copy to the name servers. Touches no other record and no other file.
// Usage: php pos-address-fix.php /path/to/app /path/to/file
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\RaFrontendSites as F;
use Illuminate\Support\Facades\{Crypt, DB};

$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $uapi = new ReflectionMethod($cp, 'uapi');
$known = function (string $host): string {
    $s = @fsockopen('udp://ns1.supercp.com', 53, $e, $m, 2); if (!$s) return 'no answer';
    stream_set_timeout($s, 2); fwrite($s, "ab\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00".implode('', array_map(fn ($p) => chr(strlen($p)).$p, explode('.', $host)))."\x00\x00\x01\x00\x01");
    $r = (string) fread($s, 1500); fclose($s);
    return strlen($r) > 12 && unpack('n', substr($r, 6, 2))[1] ? implode('.', unpack('C4', substr($r, -4))) : 'not known';
};
$pos = [];
foreach (file($argv[2]) as $line) {
    if (!preg_match('/^([a-z0-9-]+(?:\.[a-z0-9-]+)+) (\d+)$/', trim($line), $m)) continue;
    [, $d, $shop] = $m; $shop = (int) $shop; $host = "pos.$d";
    try {
        $f = $cp->findDomain($d); if (count($f) !== 1 || $f[0]['suspended']) { echo "$d: not on exactly one active account of ours; nothing done\n"; continue; }
        $u = $f[0]['user']; $dir = (string) ($cp->subdomains($u)[$host] ?? '');
        if (!str_starts_with($dir, "/home/$u/") || str_contains($dir, '..')) { echo "$host: no folder of its own; nothing done\n"; continue; }
        $dir = substr($dir, strlen("/home/$u/")); $site = DB::table(F::TABLE)->where('host', $host)->first();
        if ($site && (int) $site->ra_shop_id !== $shop) { echo "$host: belongs to shop {$site->ra_shop_id}; nothing done\n"; continue; }
        if (!$site) {
            $s = DB::table('ra_shops')->where('id', $shop)->where('status', 'approved')->first();
            $have = array_values(array_diff($cp->listFiles($u, $dir) ?? ['?'], ['.well-known', 'cgi-bin']));
            if (!$s || $have) { echo "$host: ".($s ? 'its folder already has '.implode(' ', $have) : 'shop not found').'; nothing done'."\n"; continue; }
            $like = DB::table(F::TABLE)->where('ra_shop_id', $shop)->where('host', 'like', 'pos.%')->orderBy('id')->first();
            $id = DB::table(F::TABLE)->insertGetId(['host' => $host, 'slug' => F::slug($host), 'ra_shop_id' => $shop, 'default_branch_id' => $like->default_branch_id ?? $s->main_branch_id, 'secret' => Crypt::encryptString(F::newSecret()),
                'status' => 'active', 'storefront_enabled' => false, 'notes' => 'Second POS address', 'created_at' => now(), 'updated_at' => now()]);
            F::forgetInstalled(); $site = DB::table(F::TABLE)->find($id);
            foreach (F::packageFiles($site) as $n => $body) { $sub = str_contains($n, '/') ? $dir.'/'.dirname($n) : $dir; if ($sub !== $dir) $cp->ensureDir($u, $sub); $cp->writeFile($u, $sub, basename($n), $body); }
            DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'frontend_site.connected', 'details' => json_encode(['host' => $host, 'why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]);
            echo "$host: connected to shop $shop\n";
        }
        if (($k = $known($host)) !== 'not known') { echo "$host: name server says $k already\n"; continue; }
        $serial = null; $rec = null;
        foreach ((array) $uapi->invoke($cp, $u, 'DNS', 'parse_zone', ['zone' => $d]) as $r) {
            if (($r['type'] ?? '') !== 'record') continue;
            $n = rtrim(base64_decode($r['dname_b64']), '.');
            if ($r['record_type'] === 'SOA') $serial = base64_decode($r['data_b64'][2]);
            if ($r['record_type'] === 'A' && in_array($n, ['pos', $host], true)) $rec = $r;
        }
        if (!$serial || !$rec) { echo "$host: no record in the hosting's copy; nothing changed\n"; continue; }
        $uapi->invoke($cp, $u, 'DNS', 'mass_edit_zone', ['zone' => $d, 'serial' => $serial, 'edit' => json_encode(['line_index' => (int) $rec['line_index'], 'dname' => 'pos', 'ttl' => (int) $rec['ttl'] === 3600 ? 3500 : 3600, 'record_type' => 'A', 'data' => [base64_decode($rec['data_b64'][0])]])]);
        echo "$host: same address saved again\n"; $pos[$host] = true;
    } catch (Throwable $e) { echo "$d: ".mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 250)."\n"; }
}
for ($i = 0; $i < 9 && $pos; $i++) { sleep(5); foreach (array_keys($pos) as $h) if (($k = $known($h)) !== 'not known') { echo "$h: name server now says $k\n"; unset($pos[$h]); } }
foreach (array_keys($pos) as $h) echo "$h: the name server still does not know it after 45 seconds\n";
