<?php
// Changes named files of one shop's own website from a private plan. Every file is copied to a dated folder outside the public folder first.
// Plan (json, private): {domain, check:[addresses that must answer 200], edits:[{file, find, replace}], files:[{file, b64}], away:[file]}
// look: is every change possible. apply: back up, write, read back, open the check pages; anything wrong puts all files back. undo: puts the last backup back.
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$do, $planFile, $noteFile] = [$argv[2], $argv[3], $argv[4]]; $p = json_decode((string) file_get_contents($planFile), true); if (!$p) exit("FAIL: plan\n");
$cp = app(App\Services\RaHostingAutoSetup::class)->driver(); $uapi = new ReflectionMethod($cp, 'uapi'); $f = $cp->findDomain($p['domain']); if (count($f) !== 1) exit("FAIL: account\n");
$u = $f[0]['user']; $root = ltrim(substr($f[0]['docroot'], strlen("/home/$u")), '/');
// update_html_document_encoding=0: without it cPanel leaves the charset line out of a page it reads, and a "put back" would lose it.
$exact = function (string $path) use ($cp, $u, $uapi) {
    try { $d = $uapi->invoke($cp, $u, 'Fileman', 'get_file_content', ['dir' => "/home/$u/".dirname($path), 'file' => basename($path), 'update_html_document_encoding' => 0]); }
    catch (RuntimeException $e) { if (preg_match('/(not exist|no such file|cannot find|not found)/i', $e->getMessage())) return null; throw $e; }
    return is_array($d) ? (string) ($d['content'] ?? '') : null;
};
$read = fn (string $file) => $exact("$root/$file");
$write = function (string $file, string $text) use ($cp, $u, $root, $uapi) {
    $cs = preg_match('//u', $text) ? 'UTF-8' : 'ISO-8859-1'; $dir = dirname("$root/$file");
    $uapi->invoke($cp, $u, 'Fileman', 'save_file_content', ['dir' => "/home/$u/$dir", 'file' => basename($file), 'content' => $text, 'from_charset' => $cs, 'to_charset' => $cs, 'fallback' => 0]);
};
$open = function (string $path) use ($p) {
    $c = curl_init("https://{$p['domain']}$path"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'Mozilla/5.0 (site owner check)', CURLOPT_RESOLVE => ["{$p['domain']}:443:68.66.200.207"]]);
    $b = (string) curl_exec($c); return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), strlen($b)];
};
$undo = function (array $n) use ($write, $read, $cp, $u, $root) {
    foreach ($n['old'] as $file => $b64) { $write($file, base64_decode($b64)); echo $read($file) === base64_decode($b64) ? "put back $file\n" : "CHECK $file\n"; }
    foreach ($n['new'] as $file) { try { $cp->removeOwnFile($u, dirname("$root/$file"), basename($file)); echo "taken away $file\n"; } catch (Throwable) { echo "was not there: $file\n"; } }
};
try {
    if ($do === 'undo') { $undo(json_decode((string) file_get_contents($noteFile), true)); exit; }
    // The exact copies in one earlier backup go back over the files that differ from them.
    if ($do === 'exact') {
        $from = (string) ($p['exact'] ?? ''); if (!preg_match('~^ra-backups/site-before-[0-9]{8}-[0-9]{6}$~D', $from)) exit("FAIL: the plan names no backup\n"); $n = 0;
        foreach (array_unique(array_merge(array_column($p['edits'] ?? [], 'file'), array_column($p['files'] ?? [], 'file'), $p['away'] ?? [])) as $file) {
            $was = $exact("$from/$file"); if ($was === null) continue; $n++;
            if ($read($file) === $was) { echo "same $file\n"; continue; }
            $cp->copy($u, "$from/$file", dirname("$root/$file")); echo ($read($file) === $was ? 'put back exactly ' : 'CHECK ')."$file\n";
        }
        exit("$n files looked at\n");
    }
    $old = $new = $now = []; $bad = 0;
    foreach ($p['edits'] ?? [] as $e) {
        $old[$e['file']] ??= $now[$e['file']] = (string) $read($e['file']); $n = substr_count($now[$e['file']], $e['find']);
        if ($n !== 1) { echo "FAIL {$e['file']}: found $n times: ".mb_substr(trim($e['find']), 0, 60)."\n"; $bad++; continue; }
        $now[$e['file']] = str_replace($e['find'], $e['replace'], $now[$e['file']]);
    }
    foreach ($p['files'] ?? [] as $x) { try { $had = $read($x['file']); } catch (Throwable) { $had = null; } if ($had !== null && $had !== '') $old[$x['file']] = $had; else $new[] = $x['file']; $now[$x['file']] = base64_decode($x['b64']); }
    foreach ($p['away'] ?? [] as $x) { $t = $read($x); if ($t !== null && ($t !== '' || !empty($p['empty_away']))) $old[$x] = $t; }
    foreach ($now as $file => $text) if (str_ends_with($file, '.php') && !str_ends_with($file, '.blade.php')) { $t = tempnam(sys_get_temp_dir(), 'x'); file_put_contents($t, $text); exec(escapeshellarg(PHP_BINARY)." -l $t 2>&1", $o, $rc); unlink($t); if ($rc) { echo "FAIL $file does not read as PHP\n"; $bad++; } }
    foreach ($p['check'] as $path) { [$s, $z] = $open($path); echo "before $path: $s, $z bytes\n"; if ($s !== 200) $bad++; }
    echo count($old).' files change, '.count($new)." files are new, $bad problems\n"; if ($bad || $do !== 'apply') exit;
    $dir = 'ra-backups/site-before-'.gmdate('Ymd-His'); foreach ($old as $file => $text) { $cp->ensureDir($u, "$dir/".dirname($file)); $cp->copy($u, "$root/$file", "$dir/".dirname($file)); if ($exact("$dir/$file") !== $text) exit("FAIL: copy of $file is not the same; nothing changed\n"); }
    file_put_contents($noteFile, json_encode($note = ['at' => gmdate('c'), 'dir' => $dir, 'old' => array_map('base64_encode', $old), 'new' => $new])); chmod($noteFile, 0600); copy($noteFile, $k = preg_replace('/\.json$/', '-'.preg_replace('/[^a-z0-9]/', '-', $p['domain']).gmdate('-Ymd-His').'.json', $noteFile)); chmod($k, 0600); echo 'backed up '.count($old)." files in $dir\n";
    // New files first, so nothing ever points at a file that is not there yet.
    uksort($now, fn ($a, $b) => in_array($b, $new) <=> in_array($a, $new));
    foreach ($new as $file) $cp->ensureDir($u, dirname("$root/$file")); // a new file may need its folder
    $ok = true; foreach ($now as $file => $text) { $write($file, $text); if (preg_match('//u', $text) && $read($file) !== $text) { echo "FAIL $file did not save the same\n"; $ok = false; } }
    foreach ($p['away'] ?? [] as $x) if (isset($old[$x])) $cp->removeOwnFile($u, dirname("$root/$x"), basename($x));
    sleep(3); foreach (array_merge($p['check'], $p['after'] ?? []) as $path) { [$s, $z] = $open($path); echo "after $path: $s, $z bytes\n"; if ($s !== 200 || $z < (str_ends_with($path, '.txt') ? 20 : 100)) { echo "not right: $path\n"; $ok = false; } }
    if (!$ok) { echo "something is wrong: putting everything back\n"; $undo($note); } else echo "DONE\n";
} catch (Throwable $e) { echo 'FAIL: '.mb_substr(str_replace((string) config('ra_hosting_setup.whm.token'), '***', $e->getMessage()), 0, 250)."\n"; if (isset($note)) { echo "stopped part way: putting everything back\n"; $undo($note); } }
