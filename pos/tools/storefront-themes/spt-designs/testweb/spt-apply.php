<?php
// Puts the SPT design the owner chose in the POS onto sptmanchester.co.uk, or undoes the last switch.
// Lives in the kwikfixphones hosting account (testweb1.sptmanchester.co.uk), next to the site it changes.
//
// It takes no instructions from the request: anyone may call it, and it only ever does what the POS says, read
// over HTTPS from POS_SETTINGS. The POS offers a request only after the SPT owner has signed in and confirmed,
// only while RA_SPT_SITE_SWITCH_ENABLED is on, and only for 30 minutes. Each ticket is done once.
//
// Switch: back up every file of the current site (outside the web folder), then copy the chosen design's
// site build and spt-live.php in. Undo: put the last backup's files back. It never touches DNS, SPT's backend,
// SPT's admin or its apps. Afterwards spt-design.json on the site says which design is live; the POS reads it.
declare(strict_types=1);
header('Content-Type: application/json');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

const POS_SETTINGS = 'https://pos.sptmanchester.co.uk/pos/spt-site/settings.json';
const HOME = '/home/kwikfixphones';
const SITE = HOME . '/sptmanchester.co.uk';
const DESIGNS = HOME . '/spt-site-designs';     // <slug>.html site builds + spt-live.php, not public
const BACKUPS = HOME . '/spt-site-backups';      // one folder per switch, not public
const OURS = ['spt-live.php', 'spt-design.json'];

/** A design is any <slug>.html we have put in DESIGNS. */
function known(string $d): bool { return preg_match('/^[a-z]{3,30}$/', $d) === 1 && is_file(DESIGNS . "/$d.html"); }

function done(array $r, int $code = 200): never { http_response_code($code); echo json_encode($r), "\n"; exit; }

$lock = fopen(HOME . '/.spt-apply.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) done(['ok' => false, 'why' => 'busy'], 409);

$ch = curl_init(POS_SETTINGS);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => ['Accept: application/json']]);
$body = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
$s = ($body !== false && $code === 200) ? json_decode((string) $body, true) : null;
if (!is_array($s)) done(['ok' => false, 'why' => 'pos unreachable'], 502);
$req = $s['request'] ?? null;
if (!is_array($req)) done(['ok' => true, 'nothing' => true]);

$action = (string) ($req['action'] ?? ''); $ticket = (string) ($req['ticket'] ?? ''); $design = (string) ($req['design'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $ticket) || !in_array($action, ['switch', 'undo'], true)) done(['ok' => false, 'why' => 'bad request'], 422);
$doneLog = HOME . '/.spt-apply.done';
$seen = is_file($doneLog) ? file($doneLog, FILE_IGNORE_NEW_LINES) : [];
if (in_array($ticket, $seen, true)) done(['ok' => true, 'already' => true]);

/** Copies a folder's files (not sub-folders' web caches) one to one. */
function copy_tree(string $from, string $to, array $skip = []): void
{
    if (!is_dir($to) && !mkdir($to, 0750, true)) throw new RuntimeException('cannot make ' . basename($to));
    foreach (scandir($from) as $f) {
        if ($f === '.' || $f === '..' || in_array($f, $skip, true)) continue;
        $a = "$from/$f"; $b = "$to/$f";
        if (is_link($a)) continue;
        if (is_dir($a)) copy_tree($a, $b, $skip);
        elseif (!copy($a, $b)) throw new RuntimeException('cannot copy ' . $f);
    }
}
function put(string $file, string $content): void
{
    if (file_put_contents($file . '.tmp', $content, LOCK_EX) === false || !rename($file . '.tmp', $file)) throw new RuntimeException('cannot write ' . basename($file));
}

try {
    if ($action === 'switch') {
        if (!known($design)) done(['ok' => false, 'why' => 'unknown design'], 422);
        $html = @file_get_contents(DESIGNS . "/$design.html"); $adapter = @file_get_contents(DESIGNS . '/spt-live.php');
        if (!$html || strlen($html) < 50000 || !str_contains($html, 'spt-live.php') || !$adapter) done(['ok' => false, 'why' => 'design files missing'], 500);
        $backup = BACKUPS . '/' . gmdate('Ymd-His') . '-' . substr($ticket, 0, 8);
        copy_tree(SITE, $backup, ['.spt-cache']);
        if (!is_file("$backup/index.html")) throw new RuntimeException('backup incomplete');
        put(SITE . '/spt-live.php', $adapter);
        put(SITE . '/index.html', $html);
        put(SITE . '/spt-design.json', json_encode(['design' => $design, 'ticket' => $ticket, 'at' => gmdate('c'), 'backup' => basename($backup)]));
        $result = ['ok' => true, 'switched' => $design, 'backup' => basename($backup)];
    } else {
        $all = is_dir(BACKUPS) ? array_values(array_filter(scandir(BACKUPS), fn ($d) => preg_match('/^\d{8}-\d{6}-[a-f0-9]{8}$/', $d))) : [];
        if (!$all) done(['ok' => false, 'why' => 'no backup'], 409);
        sort($all); $last = BACKUPS . '/' . end($all);
        $before = @json_decode((string) @file_get_contents("$last/spt-design.json"), true);
        copy_tree($last, SITE);
        foreach (OURS as $f) if (!is_file("$last/$f") && is_file(SITE . "/$f")) unlink(SITE . "/$f");
        put(SITE . '/spt-design.json', json_encode(['design' => is_array($before) && known((string) ($before['design'] ?? '')) ? $before['design'] : 'original',
            'ticket' => $ticket, 'at' => gmdate('c'), 'restored' => basename($last)]));
        rename($last, $last . '-restored');
        $result = ['ok' => true, 'restored' => basename($last)];
    }
} catch (Throwable $e) {
    done(['ok' => false, 'why' => $e->getMessage()], 500);
}
file_put_contents($doneLog, $ticket . "\n", FILE_APPEND | LOCK_EX);
done($result);
