<?php
// One domain's address setup (the same steps the 15-minute timer runs). look: read-only. run: asks for certificates, or switches the two addresses on when they are ready.
// Usage: php setup-one.php /path/to/app /path/to/domain-file look|run     Prints no keys and no people.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\{RaExistingDomainSetup, RaHostingAutoSetup};
use App\Services\Hosting\RaNetProbe;
use Illuminate\Support\Facades\DB;
$d = trim((string) @file_get_contents($argv[2])); if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) exit("FAIL: no domain\n");
$rows = DB::table('ra_hosting_setups')->where('domain', $d)->get(); if ($rows->count() !== 1) exit("FAIL: {$rows->count()} setups for this domain\n");
$s = $rows[0]; $hosting = app(RaHostingAutoSetup::class); $cp = $hosting->driver(); $p = app(RaNetProbe::class);
echo "setup $s->id shop $s->ra_shop_id: $s->status, checked by the timer ".(RaHostingAutoSetup::enabled() ? 'yes' : 'no').", tries $s->attempts\n";
if (($argv[3] ?? '') === 'run') {
    if ($s->status === 'done') exit("already done\n");
    $r = $hosting->run((int) $s->id); echo "now: $r->status; $r->last_message\n"; $s = $r;
}
foreach (RaExistingDomainSetup::steps($s) as $k => $v) echo "  $k: ".($v['status'] ?? '').' '.($v['message'] ?? '')."\n";
$snap = json_decode((string) $s->main_snapshot, true) ?: [];
echo 'main site before: '.implode(',', $snap['a'] ?? []).' mail '.implode(',', $snap['mx'] ?? []).' answer '.($snap['web_status'] ?? '-')."\n";
echo 'main site now:    '.implode(',', $p->a($d)).' mail '.implode(',', $p->mx($d)).' answer '.$p->https("https://$d/")['status']."\n";
foreach ([$s->pos_host, $s->testweb_host] as $h) {
    $w = $p->https("https://$h/".($h === $s->pos_host ? 'login' : '')); preg_match('/<title>(.*?)<\/title>/si', $w['body'], $t);
    $ctx = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'peer_name' => $h, 'SNI_enabled' => true]]);
    $c = @stream_socket_client('ssl://'.($cp->findDomain($d)[0]['ip'] ?? $h).':443', $e, $m, 8, STREAM_CLIENT_CONNECT, $ctx); $x = $c ? openssl_x509_parse(stream_context_get_params($c)['options']['ssl']['peer_certificate']) : null;
    echo "$h: points at ".(implode(',', $p->a($h)) ?: 'nothing yet').'; opens '.($w['ok'] ? "yes, $w[status]" : 'no, '.mb_substr((string) $w['error'], 0, 90)).', titled "'.trim($t[1] ?? '').'"; our record '.DB::table('ra_frontend_sites')->where('host', $h)->value('status')
        .'; certificate '.($x ? ($x['issuer']['O'] ?? '?').' for '.($x['extensions']['subjectAltName'] ?? '').' until '.gmdate('Y-m-d H:i', $x['validTo_time_t']) : 'not read')."\n";
}
