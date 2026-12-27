<?php
// Puts one shop's own models, repairs, prices, phone and email from its old website into its empty POS (owner's yes, 27 Dec 2026).
// The list stays on the server, outside the public repository, and names the one shop. Adds only: nothing already there is changed.
// Usage: php old-site-load.php /path/to/app list.json preview|apply|undo
if (PHP_SAPI !== 'cli' || empty($argv[2])) exit("usage: old-site-load.php <app folder> <list> preview|apply|undo\n");
require $argv[1].'/vendor/autoload.php';
$app = require $argv[1].'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Prices\RaPriceModels as Models;
use App\Services\RaRetailRateSheet;
use App\Services\RaStorefrontPublicContact as Contact;
use App\Support\RaRepairServiceIdentity as Identity;
use Illuminate\Support\Facades\DB;

$mode = $argv[3] ?? 'preview';
$list = json_decode((string) file_get_contents($argv[2]), true);
if (!is_array($list) || empty($list['models'])) exit("STOPPED: the list can't be read.\n");
$shop = (int) $list['shop']; $s = DB::table('ra_shops')->where('id', $shop)->first();
if (!$s || $s->name !== $list['name'] || $s->status !== 'approved') exit("STOPPED: the shop was not found by both number and name.\n");
$owner = (int) DB::table('users')->where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->value('id');
if (!$owner) exit("STOPPED: the shop has no owner.\n");
$copies = getenv('HOME')."/backups/old-site-load-$shop-";
$others = fn () => hash('sha256', DB::table('ra_repair_services')->where('ra_shop_id', '!=', $shop)->orderBy('id')->get(['id', 'price_pence', 'is_active', 'publish_website'])->toJson().DB::table('ra_catalog_devices')->where('ra_shop_id', '!=', $shop)->orderBy('id')->get(['id', 'model', 'active'])->toJson());
$tables = ['ra_repair_services', 'ra_catalog_repair_types', 'ra_catalog_devices', 'ra_device_brands', 'ra_device_types'];
$ids = fn () => array_combine($tables, array_map(fn ($t) => DB::table($t)->where('ra_shop_id', $shop)->pluck('id')->all(), $tables));
$count = fn () => 'models '.DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->count().', repairs '.DB::table('ra_repair_services')->where('ra_shop_id', $shop)->count().', on the website '.DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('is_active', 1)->where('publish_website', 1)->count();
$was = $others();
echo "{$s->name}: now ".$count()."\n";

if ($mode === 'undo') {
    $all = glob($copies.'*.json'); if (!$all) exit("STOPPED: there is no record of a load.\n");
    $r = ['added' => []]; $kept = 0; // every load since the last undo
    foreach ($all as $file) {
        $x = (array) json_decode((string) file_get_contents($file), true);
        foreach ($x['added'] ?? [] as $t => $some) $r['added'][$t] = array_merge($r['added'][$t] ?? [], $some);
        foreach (['branch', 'contact'] as $k) $r[$k] = ($x[$k] ?? []) + ($r[$k] ?? []);
        $r['branch_id'] = $x['branch_id'] ?? $r['branch_id'] ?? null;
    }
    // A repair already used on a booking or sale stays in the records: it is only taken off sale.
    foreach ($tables as $t) foreach (array_reverse($r['added'][$t] ?? []) as $id) {
        try { DB::transaction(fn () => DB::table($t)->where('ra_shop_id', $shop)->where('id', $id)->delete()); }
        catch (Throwable) { $kept++; if ($t === 'ra_repair_services') DB::table($t)->where('id', $id)->update(['is_active' => 0, 'publish_website' => 0]); }
    }
    foreach ($r['branch'] ?? [] as $k => $v) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $r['branch_id'])->where($k, $v)->update([$k => null]);
    if (!empty($r['contact'])) { $now = Contact::saved($shop); Contact::save($shop, $owner, array_filter($now, fn ($v, $k) => ($r['contact'][$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH), Contact::revision($now)); }
    foreach ($all as $file) rename($file, $file.'.undone');
    exit("UNDONE from ".count($all)." loads: now ".$count().", in use and kept $kept. Other shops ".($others() === $was ? 'unchanged' : 'CHANGED')."\n");
}

$ours = new ReflectionMethod(Models::class, 'masterModels'); $put = new ReflectionMethod(Models::class, 'putModel');
$apply = $mode === 'apply'; $before = $ids(); $n = ['models' => 0, 'linked' => 0, 'repairs' => 0, 'already there' => 0]; $masters = []; $plain = [];
$b = DB::table('ra_branches')->where('ra_shop_id', $shop)->where('id', $s->main_branch_id)->where('is_active', 1)->whereNull('deleted_at')->first();
$fill = array_filter(['phone' => $list['phone'] ?? null, 'email' => $list['email'] ?? null], fn ($v, $k) => $v && $b && trim((string) $b->$k) === '', ARRAY_FILTER_USE_BOTH);
$saved = Contact::saved($shop); $public = array_diff_key(array_filter(['phone' => $list['phone'] ?? null, 'email' => $list['email'] ?? null]), $saved);
try {
    DB::transaction(function () use ($list, $shop, $owner, $apply, $ours, $put, &$n, &$masters, &$plain, $b, $fill, $public, $saved) {
        $sheet = app(RaRetailRateSheet::class); $types = $brands = [];
        foreach ($list['models'] as $m) {
            $type = $types[$m['type']] ??= DB::table('ra_device_types')->find(Models::add($shop, $owner, 'types', $m['type']));
            $brand = $brands[$m['type'].$m['brand']] ??= DB::table('ra_device_brands')->find(Models::add($shop, $owner, 'brands', $m['brand'], (int) $type->id));
            $masters[$m['type'].$m['brand']] ??= $ours->invoke(null, $m['type'], $m['brand']);
            $x = $masters[$m['type'].$m['brand']][Models::fold($m['name'])] ?? null;
            $id = $put->invoke(null, $shop, $owner, $brand, $type, $x->name ?? $m['name'], $x ? (int) $x->id : null, null);
            $n['models']++; if ($x) $n['linked']++; else $plain[] = $m['name'];
            foreach ($m['repairs'] as [$name, $pence]) {
                if (DB::table('ra_repair_services')->where('ra_shop_id', $shop)->where('device_id', $id)->where('repair_key', Identity::key($name))->exists()) { $n['already there']++; continue; }
                $row = ['model_id' => (string) $id, 'service' => $name, 'price' => number_format($pence / 100, 2, '.', ''), 'active' => '1', 'publish_website' => '1'];
                $sheet->write('repair', $shop, $row, $sheet->preview('repair', $shop, $row)['fingerprint']); $n['repairs']++;
            }
        }
        if ($fill) DB::table('ra_branches')->where('id', $b->id)->update($fill + ['updated_at' => now()]);
        if ($public) Contact::save($shop, $owner, $saved + $public, Contact::revision($saved));
        DB::table('ra_audit_logs')->insert(['actor_id' => null, 'ra_shop_id' => $shop, 'action' => 'catalogue.old_site_loaded', 'details' => json_encode($n + ['contact' => array_keys($fill)]), 'created_at' => now(), 'updated_at' => now()]);
        echo ($apply ? 'added: ' : 'would add: ').json_encode($n)."\nnot in our catalogue, added by name: ".implode(', ', $plain)."\nbranch gets: ".(implode(', ', array_keys($fill)) ?: 'nothing').' | website contact gets: '.(implode(', ', array_keys($public)) ?: 'nothing')."\n";
        if (!$apply) throw new LogicException('preview');
    });
} catch (LogicException $e) { if ($e->getMessage() !== 'preview') throw $e; }
if ($apply && ($n['repairs'] || $fill || $public || $ids() !== $before)) {
    $after = $ids(); $added = []; foreach ($tables as $t) $added[$t] = array_values(array_diff($after[$t], $before[$t]));
    file_put_contents($copies.gmdate('Ymd-His').'.json', json_encode(['added' => $added, 'branch_id' => $b->id ?? null, 'branch' => $fill, 'contact' => $public]));
}
echo ($apply ? 'LOADED' : 'PREVIEW ONLY').': '.$count().'. Other shops '.($others() === $was ? 'unchanged' : 'CHANGED')."\n";
