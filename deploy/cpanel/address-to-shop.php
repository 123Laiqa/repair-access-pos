<?php
// Owner asked 31 Dec 2026: one domain's pos. and testweb. addresses go to the shop that owns them. Only those two address records and their setup record change; nothing is deleted.
// Usage: address-to-shop.php <app> <file> look|try|apply|undo <backup folder>   file: {"domain","from":[shop,branch],"to":[shop,branch],"others":["other shop's hosts to compare"]}
// try does the change, looks at the pages and takes it all back. Prints no key, password or person's details.
[, $dir, $file, $mode, $keep] = $argv; require $dir.'/vendor/autoload.php'; $app = require $dir.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User; use App\Support\RaFrontendSites as F; use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth, Crypt, DB, Schema};
$j = json_decode((string) @file_get_contents($file), true) ?: exit("FAIL: no list\n"); [$fs, $fb] = $j['from']; [$ts, $tb] = $j['to']; $d = $j['domain']; $hosts = ["pos.$d", "testweb.$d"];
config(['session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'queue.default' => 'sync']); Illuminate\Support\Facades\Http::preventStrayRequests();
$name = fn (int $s) => (string) DB::table('ra_shops')->where('id', $s)->value('name');
$call = function (string $host, string $uri, ?User $u = null) use ($app) {
    $x = DB::table(F::TABLE)->where('host', $host)->first(); $t = (string) time(); $ip = '203.0.113.9'; $sig = hash_hmac('sha256', F::signatureBase($t, $host, 'GET', $uri, $ip), Crypt::decryptString($x->secret));
    $app['auth']->forgetGuards(); $app['session']->driver()->flush(); if ($u) Auth::login($u); $r = Request::create('https://'.App\Support\RaStaffPortalOrigin::UPSTREAM_HOST.$uri, 'GET', [], [], [], ['HTTP_X_RA_SITE' => $host, 'HTTP_X_RA_TS' => $t, 'HTTP_X_RA_SIG' => $sig, 'HTTP_X_RA_CLIENT_IP' => $ip, 'REMOTE_ADDR' => '127.0.0.1', 'HTTPS' => 'on']);
    try { return $app->make(Illuminate\Contracts\Http\Kernel::class)->handle($r); } catch (Throwable $e) { return new Illuminate\Http\Response(class_basename($e).' '.$e->getMessage(), 599); }
};
$pages = function (string $when) use ($call, $hosts, $j, $name, $fs, $ts) {
    echo "-- $when\n"; $app = app(); DB::beginTransaction(); // a look leaves no "last seen" behind $app['config']->set('app.debug', false);
    foreach ([...$hosts, ...($j['others'] ?? [])] as $h) { $x = DB::table(F::TABLE)->where('host', $h)->first(); if (!$x) { echo "  $h: no record\n"; continue; }
        $r = $call($h, str_starts_with($h, 'pos.') ? '/login' : '/'); $b = (string) $r->getContent(); preg_match('/<title>([^<]*)/', $b, $t);
        echo "  $h: shop $x->ra_shop_id, branch ".($x->default_branch_id ?? '-').", $x->status, answer {$r->getStatusCode()}, title \"".trim(html_entity_decode($t[1] ?? '')).'"'; foreach ([$fs, $ts] as $s) echo ', says "'.$name($s).'" '.substr_count($b, e($name($s))).'x'; echo "\n"; }
    foreach ([$fs, $ts] as $s) { $u = User::where('ra_shop_id', $s)->where('ra_role', 'owner')->where('ra_status', 'active')->first(); if (!$u) continue; $r = $call($hosts[0], '/pos', $u); echo "  owner of shop $s on {$hosts[0]}: {$r->getStatusCode()} ".preg_replace('~\?.*~', '', (string) $r->headers->get('Location'))."\n"; }
    DB::rollBack();
};
$safe = function () use ($hosts, $d, $fs, $fb, $ts, $tb, $name) {
    $rows = DB::table(F::TABLE)->whereIn('host', $hosts)->get(); if ($rows->count() !== 2 || !$rows->every(fn ($r) => (int) $r->ra_shop_id === $fs && (int) $r->default_branch_id === $fb)) return 'the two addresses are not with the expected shop and branch';
    $s = DB::table('ra_shops')->where('id', $ts)->first(); $b = DB::table('ra_branches')->where('ra_shop_id', $ts)->whereNull('deleted_at')->where('is_active', 1)->pluck('id')->all();
    if ($s?->status !== 'approved' || (int) $s->main_branch_id !== $tb || $b != [$tb]) return 'the new shop is not approved with that one branch';
    if (User::where('ra_shop_id', $ts)->where('ra_role', 'owner')->where('ra_status', 'active')->count() !== 1) return 'the new shop does not have one owner login';
    $has = []; foreach (DB::select("select table_name t, column_name c from information_schema.columns where table_schema = database() and column_name like '%branch_id'") as $x) if (!in_array($x->t, [F::TABLE, 'ra_shops'], true) && ($n = DB::table($x->t)->where($x->c, $fb)->count())) $has[] = "$x->t.$x->c $n";
    echo '  records at the old branch: '.(implode(', ', $has) ?: 'none')."\n"; $ids = $rows->pluck('id')->all(); $tie = [];
    foreach (DB::select("select table_name t, column_name c from information_schema.columns where table_schema = database() and column_name like '%site_id'") as $x) if ($n = DB::table($x->t)->whereIn($x->c, $ids)->count()) $tie[] = "$x->t.$x->c $n";
    echo '  records that name the two addresses: '.(implode(', ', $tie) ?: 'none')."\n";
    if (Schema::hasTable('ra_free_licence_domains')) foreach (DB::table('ra_free_licence_domains')->whereIn('ra_shop_id', [$fs, $ts])->orWhere('domain', $d)->get() as $l) echo "  licence address $l->domain: shop ".($l->ra_shop_id ?? '-')."\n";
    return null;
};
$move = function () use ($hosts, $d, $fs, $fb, $ts, $tb) {
    if (DB::table(F::TABLE)->whereIn('host', $hosts)->where(['ra_shop_id' => $fs, 'default_branch_id' => $fb])->update(['ra_shop_id' => $ts, 'default_branch_id' => $tb, 'updated_at' => now()]) !== 2) throw new RuntimeException('not two rows');
    DB::table('ra_hosting_setups')->where(['domain' => $d, 'ra_shop_id' => $fs])->update(['ra_shop_id' => $ts, 'updated_at' => now()]);
    foreach ([$fs, $ts] as $s) DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $s, 'action' => 'frontend_site.moved_shop', 'details' => json_encode(['domain' => $d, 'from' => $fs, 'to' => $ts, 'branch_id' => $tb, 'why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]); F::forgetInstalled();
};
if ($mode === 'undo') { $k = json_decode((string) @file_get_contents("$keep/last.json"), true) ?: exit("FAIL: no copy\n");
    DB::transaction(function () use ($k) { foreach ($k['sites'] as $r) DB::table(F::TABLE)->where('id', $r['id'])->update(['ra_shop_id' => $r['ra_shop_id'], 'default_branch_id' => $r['default_branch_id'], 'updated_at' => now()]); foreach ($k['setups'] as $r) DB::table('ra_hosting_setups')->where('id', $r['id'])->update(['ra_shop_id' => $r['ra_shop_id'], 'updated_at' => now()]); }); $pages('put back'); exit("ADDRESS=undone\n"); }
$pages('now'); if ($mode === 'look') { Illuminate\Support\Facades\Http::allowStrayRequests();
    foreach (['https://pos.'.$d.'/login', 'https://testweb.'.$d.'/', "https://$d/"] as $u) { $c = curl_init($u); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 20, CURLOPT_RESOLVE => array_map(fn ($h) => "$h:443:68.66.200.207", $hosts), CURLOPT_USERAGENT => 'Mozilla/5.0']); $b = (string) curl_exec($c); preg_match('/<title>([^<]*)/', $b, $t); echo "  public $u: ".curl_getinfo($c, CURLINFO_RESPONSE_CODE).' "'.trim($t[1] ?? '')."\", from our POS: ".(str_contains($b, 'ra-') && str_contains($b, 'Repair Access') ? 'yes' : 'no')."\n"; }
    foreach (DB::table('ra_user_notifications')->whereIn('ra_shop_id', [$fs, $ts])->where('created_at', '>', now()->subDay())->get() as $n) echo "  notice at shop $n->ra_shop_id, $n->created_at: ".mb_substr((string) ($n->title ?? $n->dedupe_key ?? ''), 0, 120)."\n"; } if ($mode === 'look') exit("ADDRESS=looked\n"); if ($why = $safe()) exit("STOPPED: $why; nothing changed\n");
if ($mode === 'try') { DB::beginTransaction(); try { $move(); $pages('after the move (taken back)'); } finally { while (DB::transactionLevel()) DB::rollBack(); } exit("ADDRESS=tried, nothing changed\n"); }
if ($mode !== 'apply') exit("FAIL: look, try, apply or undo\n");
umask(0077); @mkdir($keep, 0700, true); $copy = json_encode(['sites' => DB::table(F::TABLE)->whereIn('host', $hosts)->get(), 'setups' => DB::table('ra_hosting_setups')->where('domain', $d)->get()]);
if (!file_put_contents("$keep/last.json", $copy) || !file_put_contents("$keep/$d-".gmdate('Ymd-His').'.json', $copy)) exit("FAIL: no copy kept; nothing changed\n");
DB::transaction($move); if ($j['unseen'] ?? []) echo '  last seen cleared: '.DB::table(F::TABLE)->whereIn('host', $j['unseen'])->where('last_seen_at', '>=', '2026-12-31 10:28:00')->where('last_seen_at', '<', '2026-12-31 10:29:00')->update(['last_seen_at' => null])."\n"; // an earlier look of ours had set it
$pages('after the move'); echo "ADDRESS=moved\n";
