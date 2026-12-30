<?php
// Read-only: is everything there to add shops or branches? Prints shop, branch, address and folder facts. No people's details, keys or passwords.
// Usage: php new-shops-look.php /path/to/app /path/to/file.json   {"shops":[ids],"domains":["example.co.uk"],"words":["part of a shop name"]}
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
$j = json_decode((string) @file_get_contents($argv[2]), true) ?: exit("FAIL: no list\n");
$ids = $j['shops'] ?? []; foreach ($j['words'] ?? [] as $w) foreach (DB::table('ra_shops')->where('name', 'like', "%$w%")->pluck('id') as $i) $ids[] = $i;
foreach (DB::table('ra_branches')->where(function ($q) use ($j) { foreach ($j['words'] ?? ['-'] as $w) $q->orWhere('name', 'like', "%$w%")->orWhere('city', 'like', "%$w%"); })->pluck('ra_shop_id') as $i) $ids[] = $i;
foreach (array_unique($ids) as $id) {
    $s = DB::table('ra_shops')->where('id', $id)->first(); if (!$s) { echo "shop $id: none\n"; continue; }
    $lic = Schema::hasTable('ra_licences') ? DB::table('ra_licences')->where('ra_shop_id', $id)->count() : '-';
    echo "== shop $id \"$s->name\" $s->status, main branch ".($s->main_branch_id ?? '-').', type '.($s->business_mode ?? '-')."\n";
    foreach (DB::table('ra_branches')->where('ra_shop_id', $id)->get() as $b) echo "  branch $b->id \"$b->name\" ".($b->is_active ? 'on' : 'off').", $b->address, $b->city, $b->postcode\n";
    foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', $id)->get() as $f) echo "  address $f->host: $f->status, branch ".($f->default_branch_id ?? '-').', website '.($f->storefront_enabled ? 'on' : 'off').', last seen '.($f->last_seen_at ?? 'never')."\n";
    if (Schema::hasTable('ra_hosting_setups')) foreach (DB::table('ra_hosting_setups')->where('ra_shop_id', $id)->get() as $h) echo '  setup '.($h->domain ?? '').' '.($h->status ?? '')."\n";
    echo "  made $s->created_at by user ".(DB::table('ra_audit_logs')->where('ra_shop_id', $id)->orderBy('id')->value('actor_id') ?? '-').'; last change '.(DB::table('ra_audit_logs')->where('ra_shop_id', $id)->orderByDesc('id')->value('created_at') ?? '-').' '.(DB::table('ra_audit_logs')->where('ra_shop_id', $id)->orderByDesc('id')->value('action') ?? '')."\n";
    foreach (DB::table('users')->where('ra_shop_id', $id)->where('ra_role', 'owner')->get() as $u) echo "  owner $u->id: email at ".substr(strrchr((string) $u->email, '@'), 1).', contact email the same '.(strtolower((string) $s->contact_email) === strtolower((string) $u->email) ? 'yes' : 'no').', person '.substr(hash('sha256', strtolower(trim($u->name)).$argv[1]), 0, 6).', signed in '.(DB::table('ra_audit_logs')->where('actor_id', $u->id)->count())." actions\n";
    $has = []; foreach (DB::select("select distinct table_name t from information_schema.columns where table_schema = database() and column_name = 'ra_shop_id'") as $t) if (($n = DB::table($t->t)->where('ra_shop_id', $id)->count())) $has[] = "$t->t $n"; echo '  holds: '.implode(', ', $has)."\n";
    if (Schema::hasTable('ra_hosting_setups')) foreach (DB::table('ra_hosting_setups')->where('ra_shop_id', $id)->get() as $h) echo "  setup says: $h->verification_status; ".($h->last_message ?? '')."\n";
    echo '  people: '.DB::table('users')->where('ra_shop_id', $id)->selectRaw('ra_role, ra_status, count(*) n')->groupBy('ra_role', 'ra_status')->get()->map(fn ($r) => "$r->n $r->ra_role $r->ra_status")->implode(', ');
    echo '; first audit: '.DB::table('ra_audit_logs')->where('ra_shop_id', $id)->orderBy('id')->limit(6)->pluck('action')->implode(', ')."\n";
}
$cp = app(App\Services\RaHostingAutoSetup::class)->driver();
foreach ($j['domains'] ?? [] as $d) {
    try { $f = $cp->findDomain($d); } catch (Throwable $e) { echo "domain $d: hosting did not answer\n"; continue; }
    echo "== domain $d: accounts on our hosting ".count($f)."\n";
    foreach ($f as $x) {
        echo "  account {$x['user']}, main domain {$x['main_domain']}, type {$x['type']}, folder {$x['docroot']}, ".($x['suspended'] ? 'SUSPENDED' : 'working')."\n";
        try { foreach ($cp->subdomains($x['user']) as $s) { $n = is_array($s) ? json_encode($s, JSON_UNESCAPED_SLASHES) : $s; if (str_contains($n, $d)) echo "  sub $n\n"; } } catch (Throwable) { echo "  subdomains not read\n"; }
    }
    foreach ([$d, "pos.$d", "testweb.$d"] as $h) { $a = gethostbynamel($h) ?: []; echo "  $h -> ".(implode(',', $a) ?: 'no record')."\n"; }
}
