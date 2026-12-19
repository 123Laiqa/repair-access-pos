<?php

namespace App\Console\Commands;

use App\Services\Spt\RaSptDashboard;
use App\Services\Spt\RaSptImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Read-only (19 Dec call): checks SPT's catalogue against the POS in the owner's order: 1 brands, 2 device types, 3 models,
 * 4 products, 5 stock and prices. Each step prints MATCH or DIFFERS with counts and up to 10 examples. Changes nothing.
 */
class RaSptStepCheck extends Command
{
    protected $signature = 'ra:spt-step-check {shop : POS shop id} {--counts : Only print this shop\'s catalogue row counts (no SPT call)}';

    protected $description = 'Read-only: compare SPT brands, device types, models, products, stock and prices with the POS, step by step';

    private static function id($v): ?string
    {
        $v = is_array($v) ? ($v['_id'] ?? null) : $v;
        return is_string($v) && preg_match('/^[a-f0-9]{24}$/', $v) ? $v : null;
    }

    public function handle(RaSptDashboard $spt): int
    {
        if ($this->option('counts')) {
            foreach (['ra_device_types', 'ra_device_brands', 'ra_device_series', 'ra_catalog_devices', 'ra_products', 'ra_stocks', 'ra_price_lists', 'ra_price_list_items', 'ra_catalog_product_details', 'ra_switch_links'] as $t)
                if (\Illuminate\Support\Facades\Schema::hasTable($t) && \Illuminate\Support\Facades\Schema::hasColumn($t, 'ra_shop_id')) $this->line($t.' '.DB::table($t)->where('ra_shop_id', (int) $this->argument('shop'))->count());
            return self::SUCCESS;
        }
        if (!RaSptDashboard::configured()) { $this->line('SPT not configured: nothing to check'); return self::SUCCESS; }
        $lists = $spt->all('/price-lists');
        foreach (self::analyse((int) $this->argument('shop'), $spt->all('/brands'), $spt->all('/devices'), $spt->all('/models'), $spt->all('/products'), $spt->allPrices(), $lists) as $l) $this->line($l);
        return self::SUCCESS;
    }

    private static function step(array &$out, string $title, array $diffs, string $counts): void
    {
        $out[] = $title.': '.($diffs ? 'DIFFERS' : 'MATCH').' ('.$counts.')';
        foreach (array_slice($diffs, 0, 10) as $d) $out[] = '    - '.$d;
        if (count($diffs) > 10) $out[] = '    ... and '.(count($diffs) - 10).' more';
    }

    /** Pure comparison, also used by the test. */
    public static function analyse(int $shop, array $brands, array $devices, array $models, array $products, array $prices, array $lists = []): array
    {
        $low = fn ($s) => mb_strtolower(trim((string) $s));
        $brandName = []; foreach ($brands as $b) if ($id = self::id($b)) $brandName[$id] = trim((string) ($b['name'] ?? ''));
        $line = []; foreach ($devices as $d) if ($id = self::id($d)) $line[$id] = trim((string) ($d['name'] ?? ''));
        $out = [];

        // 1 Brands: every SPT brand that has a model should be a POS brand (any device type).
        $used = []; foreach ($models as $m) if ($b = self::id($m['brand'] ?? null)) $used[$b] = true;
        $posBrands = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->pluck('name')->map($low)->unique()->all();
        $diffs = [];
        foreach ($brandName as $id => $n) if (isset($used[$id]) && !in_array($low($n), $posBrands, true)) $diffs[] = "SPT brand \"$n\" is not a POS brand";
        self::step($out, 'Step 1 brands', $diffs, count($brandName).' SPT brands, '.count($used).' with models; '.count($posBrands).' POS brands');

        // 2 Device types: SPT device line -> POS device type, and each linked POS model should sit in that type.
        $posTypes = DB::table('ra_device_types')->where('ra_shop_id', $shop)->pluck('name', 'id')->all();
        $want = []; foreach ($line as $id => $n) $want[$id] = RaSptImport::typeFor($n);
        $modelLinks = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'model')->pluck('local_id', 'source_id')->all();
        $posModels = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->get(['id', 'device_type_id', 'device_type', 'brand', 'model'])->keyBy('id');
        $diffs = []; $wrongType = [];
        foreach (array_unique($want) as $t) if (!in_array($low($t), array_map($low, $posTypes), true)) $diffs[] = "device type \"$t\" is not in the POS";
        foreach ($models as $m) {
            $mid = self::id($m); $did = self::id($m['device'] ?? null);
            if (!$mid || !$did || !isset($modelLinks[$mid], $posModels[$modelLinks[$mid]])) continue;
            $pm = $posModels[$modelLinks[$mid]];
            $have = $posTypes[$pm->device_type_id] ?? $pm->device_type;
            if ($low($have) !== $low($want[$did] ?? '')) $wrongType[($line[$did] ?? '?').': POS '.$have.', should be '.($want[$did] ?? '?')][] = $pm->model;
        }
        foreach ($wrongType as $k => $ms) $diffs[] = count($ms).' models in '.$k.' (e.g. '.implode(', ', array_slice($ms, 0, 3)).')';
        $map = []; foreach ($line as $id => $n) $map[] = "$n -> ".$want[$id];
        self::step($out, 'Step 2 device types', $diffs, count($line).' SPT device lines; POS types: '.implode(', ', $posTypes));
        $out[] = '    mapping: '.implode('; ', $map);

        // 3 Models: every SPT model linked to a POS model with the same name and brand.
        $diffs = []; $linked = 0;
        foreach ($models as $m) {
            $mid = self::id($m); if (!$mid) continue;
            $name = trim((string) ($m['name'] ?? '')); $brand = $brandName[self::id($m['brand'] ?? null)] ?? '';
            $pm = isset($modelLinks[$mid]) ? ($posModels[$modelLinks[$mid]] ?? null) : null;
            if (!$pm) { $diffs[] = "SPT model \"$brand $name\" has no POS model"; continue; }
            $linked++;
            if ($low($pm->model) !== $low($name)) $diffs[] = "model name differs: SPT \"$name\", POS \"$pm->model\"";
            elseif ($low($pm->brand) !== $low($brand)) $diffs[] = "brand differs for \"$name\": SPT \"$brand\", POS \"$pm->brand\"";
        }
        self::step($out, 'Step 3 models', $diffs, count($models).' SPT models, '.$linked.' linked to POS models; POS has '.count($posModels).' models');

        // 4 Products: every SPT product linked to a POS product with the same SKU; name differences listed.
        $links = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'product')->pluck('local_id', 'source_id')->all();
        $pos = DB::table('ra_products')->where('ra_shop_id', $shop)->get(['id', 'sku', 'name', 'price_pence'])->keyBy('id');
        $diffs = []; $named = 0; $linkedP = []; $byId = [];
        foreach ($products as $p) {
            $pid = self::id($p); if (!$pid) continue;
            $byId[$pid] = $p;
            $pp = isset($links[$pid]) ? ($pos[$links[$pid]] ?? null) : null;
            if (!$pp) { $diffs[] = 'SPT product '.($p['sku'] ?? '?').' "'.($p['name'] ?? '').'" has no POS product'; continue; }
            $linkedP[$pid] = $pp;
            if ($low($pp->sku) !== $low($p['sku'] ?? '')) $diffs[] = "SKU differs: SPT ".($p['sku'] ?? '')." POS $pp->sku";
            if ($low($pp->name) !== $low($p['name'] ?? '')) $named++;
        }
        $extra = $pos->count() - count(array_unique(array_values($links)));
        self::step($out, 'Step 4 products', $diffs, count($products).' SPT products, '.count($linkedP).' linked; POS has '.$pos->count().' products ('.max(0, $extra).' not from SPT); '.$named.' names differ from SPT');

        // 5 Stock and prices: POS stock (all branches) and POS price against SPT stock and website price.
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $shop)->groupBy('ra_product_id')->selectRaw('ra_product_id, SUM(quantity) q')->pluck('q', 'ra_product_id')->all();
        $web = null; foreach ($lists as $l) if (!empty($l['isDefaultForWebsite'])) $web = self::id($l);
        $diffs = []; $stockDiff = 0; $priceDiff = 0; $noPrice = 0;
        foreach ($linkedP as $pid => $pp) {
            $p = $byId[$pid];
            $s = max(0, (int) ($p['stock'] ?? 0)); $q = (int) ($stock[$pp->id] ?? 0);
            if ($s !== $q) { $stockDiff++; $diffs[] = "stock $pp->sku: SPT $s, POS $q"; }
            $own = $prices[$pid] ?? []; $v = $web ? ($own[$web]['web'] ?? $own[$web]['app'] ?? null) : null;
            if ($v === null) foreach ($own as $ch) { $v = $ch['web'] ?? $ch['app'] ?? null; if ($v !== null) break; }
            if ($v === null) { $noPrice++; continue; }
            if ((int) round($v * 100) !== (int) $pp->price_pence) { $priceDiff++; $diffs[] = "price $pp->sku: SPT £".number_format($v, 2).", POS £".number_format($pp->price_pence / 100, 2); }
        }
        self::step($out, 'Step 5 stock and prices', $diffs, $stockDiff.' stock differences, '.$priceDiff.' price differences, '.$noPrice.' products have no SPT price');
        // 6 Model order: SPT's old dashboard lists each device line's models by their `order` field. The POS shop catalogue
        // has no sort column and lists models by brand then name, so compare the two sequences per device line.
        $diffs = []; $same = 0; $lines = [];
        foreach ($models as $m) if (($mid = self::id($m)) && ($did = self::id($m['device'] ?? null)) && isset($modelLinks[$mid], $posModels[$modelLinks[$mid]])) $lines[$did][] = ['o' => (float) ($m['order'] ?? 0), 'n' => trim((string) ($m['name'] ?? '')), 'pm' => $posModels[$modelLinks[$mid]]];
        foreach ($lines as $did => $ms) {
            $spt = $ms; usort($spt, fn ($a, $b) => [$a['o'], $low($a['n'])] <=> [$b['o'], $low($b['n'])]);
            $pos = $ms; usort($pos, fn ($a, $b) => [$low($a['pm']->brand), $low($a['pm']->model)] <=> [$low($b['pm']->brand), $low($b['pm']->model)]);
            $a = array_map(fn ($x) => $x['pm']->model, $spt); $b = array_map(fn ($x) => $x['pm']->model, $pos);
            if ($a === $b) { $same++; continue; }
            $i = 0; while ($i < count($a) && $a[$i] === $b[$i]) $i++;
            $diffs[] = ($line[$did] ?? '?').' ('.count($a).' models): SPT starts '.implode(', ', array_slice($a, $i, 3)).' | POS starts '.implode(', ', array_slice($b, $i, 3)).($i ? ' (first '.$i.' agree)' : '');
        }
        self::step($out, 'Step 6 model order', $diffs, count($lines).' SPT device lines, '.$same.' in the same order; POS lists models by brand then name (no manual order column)');
        $out[] = 'Read-only: nothing was changed in the POS or in SPT.';
        return $out;
    }
}
