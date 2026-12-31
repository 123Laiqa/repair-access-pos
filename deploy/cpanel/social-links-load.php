<?php
// Loads shops' own social pages from a private, checked list. Usage: php social-links-load.php <app> <file> <backup file> look|apply|undo. Prints kinds only, no link.
// An empty cell leaves what is saved. The old rows are kept in the backup file first. A shop with a main website address in the POS is left out (our own old shop addresses are not a main website).
[$_, $dir, $json, $keep] = $argv; $mode = $argv[4] ?? 'look'; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaWebsiteSettings as W; use Illuminate\Support\Facades\DB;
$audit = fn (int $shop, string $what, array $d) => DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => $what, 'details' => json_encode($d), 'created_at' => now(), 'updated_at' => now()]);
if ($mode === 'undo') {
    $b = json_decode((string) @file_get_contents($keep), true) ?: exit("FAIL: no backup\n"); $n = 0; $left = 0;
    DB::transaction(function () use ($b, &$n, &$left, $audit) { foreach ($b as $r) {
        $q = DB::table('ra_shop_social_links')->where('ra_shop_id', $r['shop'])->where('channel', $r['channel'])->where('url', $r['new']);
        $done = $r['was'] ? $q->update(['url' => $r['was']['url'], 'visible' => $r['was']['visible'], 'checked_at' => $r['was']['checked_at'], 'updated_at' => now()]) : $q->delete();
        $done ? $n++ : $left++; if ($done) $audit((int) $r['shop'], 'website.social_link_undone', ['channel' => $r['channel']]);
    } });
    exit("put back $n, left alone $left (changed since)\nSOCIAL=undone\n");
}
$list = json_decode((string) @file_get_contents($json), true) ?: exit("FAIL: no list\n"); $all = []; $n = ['new' => 0, 'same' => 0, 'changed' => 0]; $bad = 0;
foreach ($list as $x) {
    if (!$x['shop']) continue; $shop = (int) $x['shop']; $links = array_diff_key($x['links'], ['google' => 1]); $name = DB::table('ra_shops')->where('id', $shop)->value('name');
    $main = DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->pluck('host')->merge(DB::table('ra_storefront_domains')->where('ra_shop_id', $shop)->pluck('domain'))->filter(fn ($h) => !preg_match('/^(pos\d*|testweb\d*)\.|\.phonelabsburnley\.co\.uk$/', $h))->values();
    if (!$name || $main->isNotEmpty()) { echo "$shop $name <- {$x['name']}: LEFT OUT".($main->isNotEmpty() ? ', it has a main address here: '.$main->implode(' ') : ', no such shop')."\n"; $bad += $name ? 0 : 1; continue; }
    $line = [];
    foreach ($links as $ch => $url) {
        try { if (!in_array($ch, W::SOCIALS, true) || W::httpsUrl($url, $ch, W::SOCIAL_HOSTS[$ch]) === null) throw new RuntimeException; } catch (Throwable) { $line[] = "$ch REFUSED"; $bad++; continue; }
        $was = DB::table('ra_shop_social_links')->where('ra_shop_id', $shop)->where('channel', $ch)->first(['url', 'visible', 'checked_at']);
        $s = !$was || !$was->url ? 'new' : ($was->url === $url ? 'same' : 'changed'); $n[$s]++; $line[] = "$ch $s".($was && $was->url && !$was->visible ? ' (hidden by the shop)' : '');
        $all[] = ['shop' => $shop, 'channel' => $ch, 'was' => $was ? (array) $was : null, 'new' => $url, 'visible' => $was && $was->url ? (int) $was->visible : 1];
    }
    echo "$shop $name <- {$x['name']}: ".(implode(', ', $line) ?: 'no social page in the list')."\n";
}
echo json_encode($n + ['refused' => $bad, 'total' => count($all)])."\n";
if ($bad) exit("SOCIAL=FAIL, nothing changed\n");
if ($mode !== 'apply') exit("SOCIAL=ok\n");
umask(077); if (file_exists($keep) || file_put_contents($keep, json_encode($all)) === false) exit("FAIL: no backup, nothing changed\n");
DB::transaction(function () use ($all, $audit) { foreach ($all as $r) {
    DB::table('ra_shop_social_links')->updateOrInsert(['ra_shop_id' => $r['shop'], 'channel' => $r['channel']], ['url' => $r['new'], 'visible' => $r['visible'], 'checked_at' => now(), 'updated_at' => now()] + ($r['was'] ? [] : ['created_at' => now()]));
    $audit($r['shop'], 'website.social_link_loaded', ['channel' => $r['channel'], 'by' => 'platform', 'reason' => 'checked list the owner approved']);
} });
echo 'backup: '.basename($keep)."\nSOCIAL=loaded\n";
