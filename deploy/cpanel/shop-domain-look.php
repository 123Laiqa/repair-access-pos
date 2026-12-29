<?php
// Read-only: where one shop's records mention a web address. Prints table, column, row id and only the address part of the text.
// Usage: php shop-domain-look.php /path/to/app /path/to/file   ("shop-id text" in the file)
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};

if (!preg_match('/^(\d+) ([a-z0-9.-]{4,80})$/', trim((string) file_get_contents($argv[2])), $m)) exit("FAIL: the file must hold a shop number and an address\n");
[, $shop, $text] = $m;
$cols = DB::select("select table_name t, column_name c, data_type d from information_schema.columns where table_schema = database() and data_type in ('varchar','text','mediumtext','longtext','json','char')");
$by = []; foreach ($cols as $c) $by[$c->t][] = $c->c;
foreach ($by as $t => $cs) {
    $k = $t === 'ra_shops' ? 'id' : (Schema::hasColumn($t, 'ra_shop_id') ? 'ra_shop_id' : (Schema::hasColumn($t, 'shop_id') ? 'shop_id' : null));
    if (!$k || in_array($t, ['ra_audit_logs', 'sessions'], true)) continue;
    foreach ($cs as $c) {
        $q = DB::table($t)->where($k, $shop)->where($c, 'like', "%$text%"); $n = (clone $q)->count(); if (!$n) continue;
        $row = $q->first(); $v = (string) $row->$c; preg_match_all('/[\w.@-]*'.preg_quote($text, '/').'/i', $v, $x);
        echo "$t.$c: $n rows, first id ".($row->id ?? '-').', says '.implode(' ', array_slice(array_unique(array_map(fn ($a) => str_contains($a, '@') ? '(email)@'.substr(strrchr($a, '@'), 1) : $a, $x[0])), 0, 4))."\n";
    }
}
foreach (DB::table('ra_frontend_sites')->where('ra_shop_id', $shop)->get() as $f) echo "address {$f->host}: {$f->status}, website ".($f->storefront_enabled ? 'on' : 'off').', preview only '.($f->preview_only ? 'yes' : 'no').', last used '.($f->last_seen_at ?? 'never').', '.$f->notes."\n";
echo 'people: '.DB::table('users')->where('ra_shop_id', $shop)->selectRaw('ra_role, count(*) n')->groupBy('ra_role')->get()->map(fn ($r) => "$r->n $r->ra_role")->implode(', ')."\n";
foreach (['ra_products', 'ra_sales', 'ra_repairs', 'ra_customers', 'ra_website_orders', 'ra_storefront_orders'] as $t) if (Schema::hasTable($t)) echo "$t: ".DB::table($t)->where('ra_shop_id', $shop)->count()."\n";
