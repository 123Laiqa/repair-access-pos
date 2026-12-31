<?php
// One domain's address setup (the same steps the 15-minute timer runs). look: read-only. run: asks for certificates, or switches the two addresses on when they are ready.
// Usage: php setup-one.php /path/to/app /path/to/domain-file look|run     Prints no keys and no people.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{RaExistingDomainSetup, RaHostingAutoSetup};
use Illuminate\Support\Facades\DB;

/** Asks one name server straight, past the hosting's own memory of old answers. @return string[] */
function ask(string $name, int $type, string $server): array
{
    $c = @stream_socket_client("udp://$server:53", $e, $m, 3); if (!$c) return [];
    stream_set_timeout($c, 3); $id = random_bytes(2);
    fwrite($c, $id."\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00".implode('', array_map(fn ($l) => chr(strlen($l)).$l, explode('.', $name)))."\x00".pack('nn', $type, 1));
    $r = (string) fread($c, 4096); fclose($c); if (strlen($r) < 12 || !str_starts_with($r, $id)) return [];
    $read = function (int $o) use ($r): array {
        $l = []; $end = null;
        for ($i = 0; $i < 60; $i++) {
            $n = ord($r[$o] ?? "\0"); if ($n === 0) { $end ??= $o + 1; break; }
            if ($n >= 192) { $end ??= $o + 2; $o = (($n & 63) << 8) | ord($r[$o + 1] ?? "\0"); continue; }
            $l[] = substr($r, $o + 1, $n); $o += $n + 1;
        }
        return [strtolower(implode('.', $l)), $end ?? $o];
    };
    [, $o] = $read(12); $o += 4; $out = []; $h = unpack('n4', substr($r, 4, 8));
    for ($i = 0, $n = $h[2] + $h[3]; $i < $n && $o < strlen($r); $i++) { // answers, then the "ask these servers" part
        [, $o] = $read($o); $t = unpack('n', substr($r, $o, 2))[1]; $len = unpack('n', substr($r, $o + 8, 2))[1]; $o += 10;
        if ($t === $type) $out[] = $type === 1 ? implode('.', unpack('C4', substr($r, $o, 4))) : $read($o)[0];
        $o += $len;
    }
    sort($out); return $out;
}
$d = trim((string) @file_get_contents($argv[2])); if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) exit("FAIL: no domain\n");
$rows = DB::table('ra_hosting_setups')->where('domain', $d)->get(); if ($rows->count() !== 1) exit("FAIL: {$rows->count()} setups for this domain\n");
$s = $rows[0]; $hosting = app(RaHostingAutoSetup::class); $cp = $hosting->driver(); $old = new App\Services\Hosting\PublicNetProbe();
// The same outside checks, with names taken from public DNS: the hosting can remember a moved domain's old name servers for up to two days.
$p = new class($old) implements App\Services\Hosting\RaNetProbe {
    public function __construct(private App\Services\Hosting\PublicNetProbe $own) {}
    public function txt(string $name): array { return $this->own->txt($name); }
    public function a(string $name): array { return ask($name, 1, '1.1.1.1') ?: ask($name, 1, '8.8.8.8'); }
    public function mx(string $name): array { return $this->own->mx($name); }
    public function https(string $url): array
    {
        $h = parse_url($url, PHP_URL_HOST); if (!$ip = $this->a($h)[0] ?? null) return ['ok' => false, 'status' => 0, 'error' => 'no public address', 'body' => ''];
        $c = curl_init($url); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_RESOLVE => ["$h:443:$ip"], CURLOPT_USERAGENT => 'RepairAccess-SetupCheck/1.0']);
        $b = curl_exec($c); $r = ['ok' => $b !== false, 'status' => (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'error' => $b === false ? curl_error($c) : null, 'body' => substr((string) $b, 0, 200000)]; curl_close($c);
        return $r;
    }
};
app()->instance(App\Services\Hosting\RaNetProbe::class, $p);
echo "setup $s->id shop $s->ra_shop_id: $s->status, checked by the timer ".(RaHostingAutoSetup::enabled() ? 'yes' : 'no').", tries $s->attempts\n";
if (($argv[3] ?? '') === 'run') {
    if ($s->status === 'failed' && str_contains((string) $s->last_message, 'start_autossl_check_for_one_user')) {
        DB::table('ra_hosting_setups')->where('id', $s->id)->update(['status' => 'waiting_for_operator']); $s->status = 'waiting_for_operator'; // our key may not start it; the account's own button below may
    }
    if (!in_array($s->status, ['queued', 'waiting_for_operator', 'needs_review'], true)) exit("nothing to run: $s->status\n");
    // The owner moved the domain's names since the first record was made: record the main site's address as it is now, so "unchanged" means by this setup.
    $snap = json_decode((string) $s->main_snapshot, true);
    if (is_array($snap)) { echo 'recorded main address '.implode(',', $snap['a']).' -> '.implode(',', $p->a($d))."\n"; $snap['a'] = $p->a($d); DB::table('ra_hosting_setups')->where('id', $s->id)->update(['main_snapshot' => json_encode($snap)]); }
    if (array_filter([$s->pos_host, $s->testweb_host], fn ($h) => !$p->https("https://$h/")['ok'])) {
        // The account's own "Run AutoSSL" button. The turn that switches the addresses on waits until both certificates are there.
        $u = (string) $s->cpanel_user; $go = Closure::bind(fn (string $fn) => $this->uapi($u, 'SSL', $fn), $cp, $cp::class);
        if ((int) $go('is_autossl_check_in_progress') !== 1) { $go('start_autossl_check'); echo "certificate check started for $u\n"; } else echo "certificate check still running\n";
        foreach ((array) $go('get_autossl_problems') as $x) if (in_array($x['domain'] ?? '', [$s->pos_host, $s->testweb_host], true)) echo "  $x[domain]: ".mb_substr(strip_tags((string) ($x['problem'] ?? '')), 0, 240)."\n";
        exit;
    }
    $r = $hosting->run((int) $s->id); echo "now: $r->status; $r->last_message\n"; $s = $r;
}
foreach (RaExistingDomainSetup::steps($s) as $k => $v) echo "  $k: ".($v['status'] ?? '').' '.($v['message'] ?? '')."\n";
$snap = json_decode((string) $s->main_snapshot, true) ?: [];
echo 'name servers: the hosting remembers '.implode(',', array_column(@dns_get_record($d, DNS_NS) ?: [], 'target')).'; the .uk registry says '.implode(',', ask($d, 2, gethostbyname('dns1.nic.uk'))).'; public '.implode(',', ask($d, 2, '1.1.1.1'))."\n";
foreach (ask($d, 2, gethostbyname('dns1.nic.uk')) as $n) echo "  $n: pos ".implode(',', ask($s->pos_host, 1, gethostbyname($n))).' testweb '.implode(',', ask($s->testweb_host, 1, gethostbyname($n)))."\n";
echo 'main site before: '.implode(',', $snap['a'] ?? []).' mail '.implode(',', $snap['mx'] ?? []).' answer '.($snap['web_status'] ?? '-')."\n";
echo 'main site now:    '.implode(',', $p->a($d)).' mail '.implode(',', $p->mx($d)).' answer '.$p->https("https://$d/")['status']."\n";
foreach ([$s->pos_host, $s->testweb_host] as $h) {
    $w = $p->https("https://$h/".($h === $s->pos_host ? 'login' : '')); preg_match('/<title>(.*?)<\/title>/si', $w['body'], $t);
    $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'peer_name' => $h, 'SNI_enabled' => true]]);
    $c = @stream_socket_client('ssl://'.($cp->findDomain($d)[0]['ip'] ?? $h).':443', $e, $m, 8, STREAM_CLIENT_CONNECT, $ctx); $x = $c ? openssl_x509_parse(stream_context_get_params($c)['options']['ssl']['peer_certificate']) : null;
    echo "$h: points at ".(implode(',', $p->a($h)) ?: 'nothing yet').'; opens '.($w['ok'] ? "yes, $w[status]" : 'no, '.mb_substr((string) $w['error'], 0, 90)).', titled "'.trim($t[1] ?? '').'"; our record '.DB::table('ra_frontend_sites')->where('host', $h)->value('status')
        .'; certificate '.($x ? ($x['issuer']['O'] ?? '?').' for '.($x['extensions']['subjectAltName'] ?? '').' until '.gmdate('Y-m-d H:i', $x['validTo_time_t']) : 'not read')."\n";
}
