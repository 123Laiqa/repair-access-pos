<?php
// Owner asked 31 Dec 2026: "Only shop details". Shows the public contact details saved per shop, and puts right the ones in a private list.
// Usage: shop-details.php <app> <file> look|try|set|undo <backup folder>
// file: [{"shop","branch","table":"ra_branches|ra_shops|contact|ra_shop_social_links","field","old","new"}]; a row is only changed while it still holds "old".
[, $dir, $file, $mode, $keep] = $argv; require $dir.'/vendor/autoload.php'; (require $dir.'/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\RaStorefrontPublicContact as C; use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Schema;
$shops = [3, 19, 20, 21, 22, 26, 27, 31, 39, 42, 43, 44, 45, 50];
if ($mode === 'look') {
    $has = array_values(array_filter(['name', 'address', 'address_line2', 'city', 'postcode', 'phone', 'mobile', 'landline', 'email', 'opening_hours', 'map_profile_url', 'website_fields', 'hours_structured'], fn ($c) => Schema::hasColumn('ra_branches', $c)));
    $sh = array_values(array_filter(['name', 'phone', 'website_url', 'whatsapp_url', 'terms_url', 'privacy_url', 'review_url'], fn ($c) => Schema::hasColumn('ra_shops', $c)));
    foreach ($shops as $s) { echo "== $s ".json_encode(DB::table('ra_shops')->where('id', $s)->first($sh), 320)."\n contact ".json_encode(C::saved($s), 320)."\n";
        foreach (DB::table('ra_branches')->where('ra_shop_id', $s)->where('is_active', 1)->whereNull('deleted_at')->get(array_merge(['id'], $has)) as $b) echo ' branch '.json_encode(array_filter((array) $b, fn ($v) => $v !== null && $v !== ''), 320)."\n";
        echo ' social '.json_encode(DB::table('ra_shop_social_links')->where('ra_shop_id', $s)->where('visible', 1)->pluck('url', 'channel'), 320)."\n"; }
    exit("DETAILS=looked\n");
}
$list = json_decode((string) @file_get_contents($mode === 'undo' ? "$keep/last.json" : $file), true) ?: exit("STOPPED: no list\n");
$cols = ['ra_branches' => ['phone', 'mobile', 'landline', 'map_profile_url'], 'ra_shops' => ['phone', 'terms_url', 'privacy_url', 'whatsapp_url'], 'contact' => ['address', 'phone', 'email', 'website', 'opening_hours'], 'ra_shop_social_links' => ['facebook', 'instagram', 'tiktok', 'google_map']];
$get = function (array $r) { $n = fn ($v) => $v === null || $v === '' ? null : (string) $v; return match ($r['table']) {
    'ra_branches' => $n(DB::table('ra_branches')->where('ra_shop_id', $r['shop'])->where('id', $r['branch'])->value($r['field'])),
    'ra_shops' => $n(DB::table('ra_shops')->where('id', $r['shop'])->value($r['field'])),
    'contact' => $n(C::saved($r['shop'])[$r['field']] ?? null),
    default => $n(DB::table('ra_shop_social_links')->where('ra_shop_id', $r['shop'])->where('channel', $r['field'])->value('url')) }; };
$put = function (array $r, ?string $v) { $at = ['updated_at' => now()]; match ($r['table']) {
    'ra_branches' => DB::table('ra_branches')->where('ra_shop_id', $r['shop'])->where('id', $r['branch'])->update([$r['field'] => $v] + $at),
    'ra_shops' => DB::table('ra_shops')->where('id', $r['shop'])->update([$r['field'] => $v] + $at),
    'contact' => (function () use ($r, $v) { $d = json_decode((string) DB::table('ra_shops')->where('id', $r['shop'])->value('website_public_contact'), true) ?: []; if ($v === null) unset($d[$r['field']]); else $d[$r['field']] = $v;
        DB::table('ra_shops')->where('id', $r['shop'])->update(['website_public_contact' => $d ? json_encode($d) : null]); })(),
    default => $v === null ? DB::table('ra_shop_social_links')->where('ra_shop_id', $r['shop'])->where('channel', $r['field'])->delete()
        : DB::table('ra_shop_social_links')->updateOrInsert(['ra_shop_id' => $r['shop'], 'channel' => $r['field']], ['url' => $v, 'visible' => 1, 'checked_at' => now()] + $at + ['created_at' => now()]) }; };
$done = []; DB::beginTransaction();
foreach ($list as $r) {
    [$from, $to] = $mode === 'undo' ? [$r['new'], $r['old']] : [$r['old'], $r['new']]; $now = $get($r); $w = "$r[shop] $r[table] $r[field]";
    if (!in_array($r['shop'], $shops, true) || !in_array($r['field'], $cols[$r['table']] ?? [], true) || ($r['table'] === 'ra_branches' && !DB::table('ra_branches')->where('ra_shop_id', $r['shop'])->where('id', $r['branch'])->exists())) { echo "$w: not allowed, skipped\n"; continue; }
    if ($now !== $from) { echo "$w: LEFT, holds ".json_encode($now, 320)."\n"; continue; }
    $put($r, $to); $ok = $get($r) === $to; $done[] = $r; echo "$w: ".json_encode($from, 320).' -> '.json_encode($to, 320).($ok ? '' : ' FAILED')."\n"; if (!$ok) { DB::rollBack(); exit("STOPPED\n"); }
    DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $r['shop'], 'action' => 'website.details_corrected', 'details' => json_encode(['field' => $r['field'], 'why' => 'owner asked']), 'created_at' => now(), 'updated_at' => now()]);
}
if ($mode === 'try') { DB::rollBack(); exit("DETAILS=tried ".count($done).", nothing changed\n"); }
if ($mode === 'set' && $done) { umask(0077); @mkdir($keep, 0700, true); if (is_file("$keep/last.json")) rename("$keep/last.json", "$keep/before-".date('YmdHis').'.json'); file_put_contents("$keep/last.json", json_encode($done)) || exit("FAIL: no copy\n"); }
DB::commit(); echo 'DETAILS='.$mode.' '.count($done)."\n";
