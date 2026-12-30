<?php
// Read-only: can one of our domains send email? Name servers, SPF, DKIM, and whether its mailbox exists. No passwords, no keys.
// Usage: php mail-domain-look.php /path/to/app domain mailbox
if (PHP_SAPI !== 'cli' || empty($argv[3]) || !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $argv[2]) || !preg_match('/^[a-z0-9._-]+$/', $argv[3])) exit("usage\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$d, $box] = [$argv[2], $argv[3]];
$TYPES = ['A' => 1, 'NS' => 2, 'SOA' => 6, 'MX' => 15, 'TXT' => 16];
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
            elseif ($type === 5 || $type === 2) { $j = $i; $out[] = name($r, $j); }
            elseif ($type === 15) { $j = $i + 2; $out[] = unpack('n', substr($r, $i, 2))[1].' '.name($r, $j); }
            elseif ($type === 6) { $j = $i; name($r, $j); name($r, $j); $out[] = (string) unpack('N', substr($r, $j, 4))[1]; }
            elseif ($type === 16) { $t = ''; for ($j = $i; $j < $end; $j += ord($r[$j]) + 1) $t .= substr($r, $j + 1, ord($r[$j])); $out[] = $t; }
            else $out[] = 'present';
        }
        $i = $end;
    }
    sort($out); return $out;
}

$say = fn (?array $a) => $a === null ? 'no answer' : (implode(' | ', array_map(fn ($x) => mb_substr($x, 0, 600), $a)) ?: 'nothing');
$ns = answers($d, '8.8.8.8', 2) ?? [];
echo "$d name servers: ".$say($ns)."\n";
foreach ([...array_map(fn ($n) => [$n, gethostbyname($n)], $ns), ['public 8.8.8.8', '8.8.8.8'], ['public 1.1.1.1', '1.1.1.1'], ['this hosting', '68.66.200.207']] as [$n, $ip]) {
    echo "  $n ($ip): serial ".$say(answers($d, $ip, 6)).', A '.$say(answers($d, $ip, 1)).', MX '.$say(answers($d, $ip, 15)).', mail A '.$say(answers("mail.$d", $ip, 1))
        .' | TXT '.$say(answers($d, $ip, 16)).' | default._domainkey '.$say(answers("default._domainkey.$d", $ip, 16)).' | _dmarc '.$say(answers("_dmarc.$d", $ip, 16))."\n";
}
$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
echo 'hosting connection: '.(method_exists($cp, 'findDomain') ? get_class($cp) : 'none')."\n";
try { $f = $cp->findDomain($d); } catch (Throwable $e) { echo 'look-up failed: '.mb_substr($e->getMessage(), 0, 160)."\n"; exit; }
echo 'hosting accounts we can reach with it: '.count($f)."\n";
foreach ($f as $x) {
    echo "  account {$x['user']}, {$x['type']}, suspended ".($x['suspended'] ? 'yes' : 'no')."\n";
    $u = new ReflectionMethod($cp, 'uapi');
    foreach (['mailbox' => fn () => (in_array("$box@$d", array_map(fn ($m) => strtolower(is_array($m) ? (string) ($m['email'] ?? '') : (string) $m), $cp->mailboxes($x['user'], $d)), true) ? 'exists' : 'not there').', '.count($cp->mailboxes($x['user'], $d)).' in all',
        'spf' => fn () => json_encode(array_map(fn ($r) => array_diff_key((array) $r, ['records' => 1]) + ['now' => array_column($r['records'] ?? [], 'current')], (array) $u->invoke($cp, $x['user'], 'EmailAuth', 'validate_current_spfs', ['domain' => $d]))),
        'dkim' => fn () => json_encode(array_map(fn ($r) => ['state' => $r['records'][0]['state'] ?? null, 'domain' => $r['domain'] ?? null, 'key kept here' => isset($r['records'][0]['current']) || isset($r['expected'])], (array) $u->invoke($cp, $x['user'], 'EmailAuth', 'validate_current_dkims', ['domain' => $d]))),
    ] as $k => $go) try { echo "  $k: ".mb_substr($go(), 0, 700)."\n"; } catch (Throwable $e) { echo "  $k: ".mb_substr($e->getMessage(), 0, 200)."\n"; }
}
