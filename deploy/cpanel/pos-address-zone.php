<?php
// Read-only: compares the hosting's own copy of each domain's names with what its name servers answer, record by record.
// Domains in the control file get the full list of differences; every other POS domain of ours gets one line.
// Usage: php pos-address-zone.php /path/to/app /path/to/domains
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
$whm = new ReflectionMethod($cp, 'whm'); $uapi = new ReflectionMethod($cp, 'uapi');
$TYPES = ['A' => 1, 'CNAME' => 5, 'SOA' => 6, 'MX' => 15, 'TXT' => 16, 'AAAA' => 28, 'SRV' => 33, 'CAA' => 257];
function name(string $r, int &$i): string
{
    $o = []; $back = null;
    for ($k = 0; $k < 60 && $i < strlen($r); $k++) {
        $l = ord($r[$i]);
        if ($l === 0) { $i++; break; }
        if ($l >= 192) { $back ??= $i + 2; $i = (($l & 63) << 8) | ord($r[$i + 1]); continue; }
        $o[] = substr($r, $i + 1, $l); $i += $l + 1;
    }
    if ($back !== null) $i = $back;
    return strtolower(implode('.', $o));
}
/** Every answer of one type from one server, or null when it did not answer. */
function answers(string $host, string $server, int $type): ?array
{
    $s = @fsockopen('udp://'.$server, 53, $e, $m, 2); if (!$s) return null;
    stream_set_timeout($s, 2); $id = random_bytes(2);
    fwrite($s, $id."\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00".implode('', array_map(fn ($p) => chr(strlen($p)).$p, explode('.', $host)))."\x00".pack('nn', $type, 1));
    $r = (string) fread($s, 4000); fclose($s); if (!str_starts_with($r, $id)) return null;
    if (ord($r[2]) & 2) return ['(long)'];
    $i = 12; name($r, $i); $i += 4; $out = [];
    for ($n = unpack('n', substr($r, 6, 2))[1]; $n > 0; $n--) {
        name($r, $i); $h = unpack('ntype/nclass/Nttl/nlen', substr($r, $i, 10)); $i += 10; $end = $i + $h['len'];
        if ($h['type'] === $type) {
            if ($type === 1) $out[] = implode('.', unpack('C4', substr($r, $i, 4)));
            elseif ($type === 5) { $j = $i; $out[] = name($r, $j); }
            elseif ($type === 15) { $j = $i + 2; $out[] = unpack('n', substr($r, $i, 2))[1].' '.name($r, $j); }
            elseif ($type === 6) { $j = $i; name($r, $j); name($r, $j); $out[] = (string) unpack('N', substr($r, $j, 4))[1]; }
            elseif ($type === 16) { $t = ''; for ($j = $i; $j < $end; $j += ord($r[$j]) + 1) $t .= substr($r, $j + 1, ord($r[$j])); $out[] = $t; }
            else $out[] = 'present';
        }
        $i = $end;
    }
    sort($out); return $out;
}
function short(array $v): string { return implode(' | ', array_map(fn ($x) => strlen($x) > 60 ? substr($x, 0, 24).'… ('.strlen($x).' letters)' : $x, $v)) ?: 'nothing'; }

$full = array_values(array_filter(array_map('trim', file($argv[2])), fn ($d) => preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)));
$hosts = DB::table(App\Support\RaFrontendSites::TABLE)->pluck('host')->map(fn ($h) => preg_replace('/^(testweb\d*|pos\d*|testpos\d*)\./', '', $h))->unique()->all();
foreach (array_unique([...$full, ...$hosts]) as $d) {
    try {
        $f = $cp->findDomain($d); if (count($f) !== 1) continue;
        $zone = [];
        foreach ((array) $uapi->invoke($cp, $f[0]['user'], 'DNS', 'parse_zone', ['zone' => $d]) as $r) {
            if (($r['type'] ?? '') !== 'record' || !isset($TYPES[$r['record_type']])) continue;
            $n = rtrim(base64_decode((string) $r['dname_b64']), '.'); $n = $n === $d || str_ends_with($n, ".$d") ? $n : "$n.$d";
            $v = array_map('base64_decode', $r['data_b64'] ?? []); $t = $r['record_type'];
            $abs = fn ($x) => str_ends_with($x, '.') ? rtrim(strtolower($x), '.') : ($x === '@' ? $d : strtolower($x).".$d");
            $zone["$t $n"][] = match ($t) { 'A' => $v[0], 'CNAME' => $abs($v[0]), 'MX' => $v[0].' '.$abs($v[1]), 'SOA' => $v[2], 'TXT' => implode('', $v), default => 'present' };
        }
        $ns = 'ns1.supercp.com'; $auth = array_column(@dns_get_record($d, DNS_NS) ?: [], 'target');
        $there = answers($d, $ns, 6);
        echo "$d: hosting ".($zone["SOA $d"][0] ?? '?').', name server '.short($there ?? ['no answer']).(in_array($ns, $auth, true) ? '' : '; names are kept elsewhere: '.implode(', ', $auth))."\n";
        if (!in_array($d, $full, true)) continue;
        $same = 0;
        foreach ($zone as $k => $v) { [$t, $n] = explode(' ', $k, 2); if ($t === 'SOA') continue; sort($v); $w = answers($n, $ns, $TYPES[$t]);
            if ($w === $v || ($w === ['(long)'])) { $same++; continue; } echo "   $t $n: hosting ".short($v).'; name server '.($w === null ? 'no answer' : short($w))."\n"; }
        // The other way round: common names the name server still knows that the hosting's copy has lost.
        foreach (['', 'www.', 'mail.', 'autodiscover.', 'ftp.', 'shop.', 'webmail.', 'cpanel.', '_dmarc.', 'default._domainkey.', 'google._domainkey.', 'selector1._domainkey.', 's1._domainkey.', 'k1._domainkey.', 'crm.', 'staging.'] as $p)
            foreach (['A', 'CNAME', 'MX', 'TXT'] as $t) if (!isset($zone["$t $p$d"]) && ($w = answers($p.$d, $ns, $TYPES[$t]))) { if ($t === 'A' && isset($zone["CNAME $p$d"])) continue; if ($t !== 'CNAME' && answers($p.$d, $ns, 5)) continue; echo "   ONLY ON THE NAME SERVER: $t $p$d ".short($w)."\n"; }
        echo "   the same in both: $same\n";
    } catch (Throwable $e) { echo "$d: ".mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 200)."\n"; }
}
try { $p = $whm->invoke($cp, 'myprivs'); $p = (array) data_get($p, 'privileges.0', data_get($p, 'privileges', $p)); echo 'our hosting login may: '.implode(', ', array_keys(array_filter($p, fn ($v, $k) => $v && preg_match('/dns|zone|clust|all|ssl/i', (string) $k), ARRAY_FILTER_USE_BOTH)))."\n"; } catch (Throwable $e) { echo 'privileges: '.mb_substr($e->getMessage(), 0, 150)."\n"; }
