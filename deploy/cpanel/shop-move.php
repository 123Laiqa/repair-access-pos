<?php
// Owner asked (29 Dec 2026): one shop moves to another web address. File: "shop-id old-domain new-domain". Deletes nothing.
// add: gives the shop testweb.<new> like its old one and points its website and privacy links to the new domain (old values printed).
// off: switches the old pos and testweb addresses off, and only when both new ones open for the public.
// offnow: the same without waiting, when the owner says so.
// Usage: php shop-move.php /path/to/app /path/to/file add|off|offnow
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\RaFrontendSites as F;
use Illuminate\Support\Facades\{Crypt, DB};

if (!preg_match('/^(\d+) ([a-z0-9.-]+\.[a-z]+) ([a-z0-9.-]+\.[a-z]+)$/', trim((string) file_get_contents($argv[2])), $m)) exit("FAIL: the file must hold a shop number, the old domain and the new one\n");
[, $shop, $old, $new] = $m; $shop = (int) $shop; $s = DB::table('ra_shops')->where('id', $shop)->first() ?: exit("FAIL: no such shop\n");
$row = fn (string $h) => DB::table(F::TABLE)->where('host', $h)->where('ra_shop_id', $shop)->first();
$log = fn (string $a, array $d) => DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => $a, 'details' => json_encode($d + ['why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]);
$row("pos.$new") ?: exit("FAIL: pos.$new is not this shop's address yet\n");

if ($argv[3] === 'add') {
    $cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $host = "testweb.$new"; $like = $row("testweb.$old");
    $f = $cp->findDomain($new); if (count($f) !== 1 || $f[0]['suspended'] || !$like) exit("FAIL: account or old test website not found; nothing changed\n");
    $u = $f[0]['user'];
    if (DB::table(F::TABLE)->where('host', $host)->where('ra_shop_id', '!=', $shop)->exists()) exit("FAIL: $host belongs to another shop\n");
    if (!isset($cp->subdomains($u)[$host])) { $cp->addSubdomain($u, 'testweb', $new, $host); echo "$host: address added\n"; }
    $dir = (string) ($cp->subdomains($u)[$host] ?? ''); if (!str_starts_with($dir, "/home/$u/") || str_contains($dir, '..') || $dir === $f[0]['docroot']) exit("FAIL: no folder of its own\n");
    $dir = substr($dir, strlen("/home/$u/"));
    if (!$row($host)) {
        if ($x = array_values(array_diff($cp->listFiles($u, $dir) ?? [], ['.well-known', 'cgi-bin', '.htaccess']))) exit("FAIL: its folder already has ".implode(' ', $x)."\n");
        DB::table(F::TABLE)->insert(['host' => $host, 'slug' => F::slug($host), 'ra_shop_id' => $shop, 'default_branch_id' => $like->default_branch_id, 'secret' => Crypt::encryptString(F::newSecret()), 'status' => 'active',
            'storefront_enabled' => $like->storefront_enabled, 'preview_only' => $like->preview_only, 'notes' => 'Test website', 'created_at' => now(), 'updated_at' => now()]);
        F::forgetInstalled(); $log('frontend_site.connected', ['host' => $host]);
    }
    foreach (F::packageFiles($row($host)) as $n => $body) { $sub = str_contains($n, '/') ? $dir.'/'.dirname($n) : $dir; if ($sub !== $dir) $cp->ensureDir($u, $sub); if ($cp->readFile($u, $sub, basename($n)) !== $body) $cp->writeFile($u, $sub, basename($n), $body); }
    echo "$host: connected to shop $shop\n";
    $was = ['website_url' => $s->website_url, 'privacy_url' => $s->privacy_url]; $to = ['website_url' => "https://$new/", 'privacy_url' => "https://$new/privacy/"];
    $to = array_filter($to, fn ($v, $k) => str_contains((string) $was[$k], $old), ARRAY_FILTER_USE_BOTH);
    if ($to) { DB::table('ra_shops')->where('id', $shop)->update($to + ['updated_at' => now()]); $log('shop.address_moved', ['was' => $was, 'now' => $to]); }
    foreach ($to as $k => $v) echo "$k: was {$was[$k]}, now $v\n";
}
$ready = true;
foreach (['pos' => '/login', 'testweb' => '/'] as $l => $path) {
    foreach (['' => null, ' asked straight at the server' => '68.66.200.207'] as $how => $ip) {
        $c = curl_init("https://$l.$new$path"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => true] + ($ip ? [CURLOPT_RESOLVE => ["$l.$new:443:$ip"]] : []));
        $b = curl_exec($c); $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE); preg_match('/<title>(.*?)<\/title>/si', (string) $b, $t);
        echo "$l.$new$how: ".($b === false ? curl_error($c) : "$code, \"".trim($t[1] ?? '').'"')."\n"; if (!$ip && $code !== 200) $ready = false;
    }
}
if (in_array($argv[3], ['off', 'offnow'], true)) {
    if (!$ready && $argv[3] === 'off') exit("WAITING: the new addresses do not both open yet, so the old ones stay on\n");
    foreach (["pos.$old", "testweb.$old"] as $h) if (($x = $row($h)) && $x->status === 'active') { DB::table(F::TABLE)->where('id', $x->id)->update(['status' => 'disabled', 'updated_at' => now()]); $log('frontend_site.disable', ['host' => $h]); echo "$h: switched off\n"; }
    F::forgetInstalled();
}
