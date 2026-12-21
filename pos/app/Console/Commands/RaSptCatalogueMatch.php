<?php

namespace App\Console\Commands;

use App\Services\Spt\RaSptDashboard;
use App\Services\Spt\RaSptImport;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Read-only dry run (19 Dec call): for every POS product of the SPT shop, work out the brand, device type and model it
 * belongs to from SPT's old dashboard (Brand > Device line > Model), keeping SPT's own IDs. Changes nothing in the POS
 * or in SPT. Prints counts, the device-line mapping and examples; writes the full list as CSV when --csv is given.
 * Catalogue data only (no customers).
 */
class RaSptCatalogueMatch extends Command
{
    protected $signature = 'ra:spt-catalogue-match {shop : POS shop id} {--csv= : Write the full list to this file}';

    protected $description = 'Read-only: match the SPT shop\'s POS products to brand, device type and model from SPT';

    private static function id($v): ?string
    {
        $v = is_array($v) ? ($v['_id'] ?? null) : $v;
        return is_string($v) && preg_match('/^[a-f0-9]{24}$/', $v) ? $v : null;
    }

    public function handle(RaSptDashboard $spt): int
    {
        $shop = (int) $this->argument('shop');
        if (!RaSptDashboard::configured()) { $this->line('SPT not configured: nothing to check'); return self::SUCCESS; }
        $result = self::analyse($shop, $spt->all('/brands'), $spt->all('/devices'), $spt->all('/models'), $spt->all('/products'), $spt->allPrices());
        foreach ($result['lines'] as $l) $this->line($l);
        if ($path = $this->option('csv')) {
            $f = fopen($path, 'w');
            fputcsv($f, array_keys($result['rows'][0] ?? ['status' => '']));
            foreach ($result['rows'] as $r) fputcsv($f, $r);
            fclose($f);
            $this->line('full list: '.basename($path).' ('.count($result['rows']).' rows)');
        }
        return self::SUCCESS;
    }

    /** Brand + model + part, without repeating words: "Xiaomi Redmi" + "Redmi Note 15" gives "Xiaomi Redmi Note 15 …". */
    public static function suggest(string $brand, string $model, string $name): string
    {
        $base = trim(($model !== '' && mb_stripos($name, $model) !== false) ? $name : "$model $name");
        $words = preg_split('/\s+/', trim($brand)) ?: [];
        for ($k = count($words); $k > 0; $k--) {
            $tail = implode(' ', array_slice($words, -$k));
            if (mb_stripos($base.' ', $tail.' ') === 0) return trim(implode(' ', array_slice($words, 0, -$k)).' '.$base);
        }
        return trim($brand.' '.$base);
    }

    /** Pure analysis, also used by the test. */
    public static function analyse(int $shop, array $brands, array $devices, array $models, array $products, array $prices): array
    {
        $brandName = []; foreach ($brands as $b) if ($id = self::id($b)) $brandName[$id] = trim((string) ($b['name'] ?? ''));
        $device = []; foreach ($devices as $d) if ($id = self::id($d)) $device[$id] = $d;
        $model = []; foreach ($models as $m) if ($id = self::id($m)) $model[$id] = $m;
        $sptProduct = []; $sptBySku = [];
        foreach ($products as $p) if ($id = self::id($p)) { $sptProduct[$id] = $p; $sku = mb_strtolower(trim((string) ($p['sku'] ?? ''))); if ($sku !== '') $sptBySku[$sku][] = $id; }

        $links = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'product')->pluck('source_id', 'local_id')->all();
        $modelLinks = DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', RaSptImport::SOURCE)->where('kind', 'model')->pluck('local_id', 'source_id')->all();
        $pos = DB::table('ra_products')->where('ra_shop_id', $shop)->orderBy('id')->get(['id', 'sku', 'name', 'category', 'price_pence', 'is_active']);

        $rows = []; $status = []; $examples = []; $lines = []; $deviceUse = []; $categoryUse = []; $groups = []; $usedSpt = [];
        foreach ($pos as $p) {
            $sid = $links[$p->id] ?? null; $via = 'link';
            if (!$sid) { $c = $sptBySku[mb_strtolower(trim((string) $p->sku))] ?? []; if (count($c) === 1) { $sid = $c[0]; $via = 'sku'; } }
            $sp = $sid ? ($sptProduct[$sid] ?? null) : null;
            $mid = $sp ? self::id($sp['model'] ?? null) : null;
            $m = $mid ? ($model[$mid] ?? null) : null;
            $did = $m ? self::id($m['device'] ?? null) : null;
            $bid = $m ? self::id($m['brand'] ?? null) : null;
            $brand = $bid ? ($brandName[$bid] ?? '') : '';
            if ($brand === '' && $sp) $brand = trim((string) Arr::get($sp, 'brand.name', ''));
            $line = $did ? trim((string) ($device[$did]['name'] ?? '')) : '';
            $type = $line !== '' ? RaSptImport::typeFor($line) : '';
            $modelName = $m ? trim((string) ($m['name'] ?? '')) : '';
            $why = match (true) {
                !$sid => 'not from SPT (no SPT link and no single SKU match)',
                !$sp => 'its SPT product no longer exists in SPT',
                !$mid => 'SPT product has no model',
                !$m => 'SPT model not found',
                $brand === '' => 'no brand in SPT',
                $line === '' => 'no device line in SPT',
                default => null,
            };
            $st = $why ? 'unmatched' : 'matched';
            $status[$st] = ($status[$st] ?? 0) + 1;
            if ($why) { $status['why: '.$why] = ($status['why: '.$why] ?? 0) + 1; if (count($examples[$why] ?? []) < 5) $examples[$why][] = $p->sku.' "'.$p->name.'"'; }
            if ($via === 'sku' && $sid) $status['found by SKU only (no link)'] = ($status['found by SKU only (no link)'] ?? 0) + 1;
            if ($sid) $usedSpt[$sid] = true;
            if (!$why) {
                $deviceUse["$brand|$line|$type"] = ($deviceUse["$brand|$line|$type"] ?? 0) + 1;
                $groups[$mid.'|'.mb_strtolower(trim((string) $p->name))][] = $p->sku;
                if (!isset($modelLinks[$mid])) $status['model not yet in POS catalogue'] = ($status['model not yet in POS catalogue'] ?? 0) + 1;
            }
            $categoryUse[$p->category ?: '(none)'] = ($categoryUse[$p->category ?: '(none)'] ?? 0) + 1;
            if ((int) $p->price_pence === 0) $status['price £0.00 in POS'] = ($status['price £0.00 in POS'] ?? 0) + 1;
            if ($sid && empty($prices[$sid])) $status['no price set in SPT'] = ($status['no price set in SPT'] ?? 0) + 1;
            $rows[] = ['status' => $st, 'reason' => $why ?? '', 'pos_id' => $p->id, 'sku' => $p->sku, 'pos_name' => $p->name, 'pos_category' => $p->category,
                'price' => number_format($p->price_pence / 100, 2, '.', ''), 'brand' => $brand, 'device_type' => $type, 'device_line' => $line, 'model' => $modelName,
                'suggested_name' => $why ? '' : self::suggest($brand, $modelName, (string) $p->name), 'spt_product_id' => $sid ?? '', 'spt_model_id' => $mid ?? '', 'pos_model_id' => $mid ? ($modelLinks[$mid] ?? '') : ''];
        }
        $dupes = array_filter($groups, fn ($g) => count($g) > 1);
        $notInPos = array_diff_key($sptProduct, $usedSpt);

        $lines[] = 'RESULT: '.($status['matched'] ?? 0).' of '.count($pos).' POS products matched to brand, device type and model; '.($status['unmatched'] ?? 0).' unmatched.';
        $lines[] = 'SPT has '.count($brandName).' brands, '.count($device).' device lines, '.count($model).' models, '.count($sptProduct).' products; '.count($notInPos).' SPT products are not in the POS.';
        foreach ($status as $k => $v) if (!in_array($k, ['matched', 'unmatched'], true)) $lines[] = '  '.$k.': '.$v;
        $lines[] = 'Duplicates (same model and same part name, more than one SKU): '.count($dupes).' groups'.($dupes ? ', e.g. '.implode('; ', array_map(fn ($g) => implode(' + ', array_slice($g, 0, 3)), array_slice($dupes, 0, 5))) : '');
        foreach ($examples as $why => $ex) $lines[] = 'Examples ('.$why.'): '.implode(', ', $ex);
        $lines[] = 'POS categories: '.implode(', ', array_map(fn ($k, $v) => "$k $v", array_keys($categoryUse), $categoryUse));
        $lines[] = 'Device line mapping (brand | SPT device line -> POS device type : products):';
        ksort($deviceUse);
        foreach ($deviceUse as $k => $n) { [$b, $l, $t] = explode('|', $k); $lines[] = "  $b | $l -> $t : $n"; }
        if ($notInPos) $lines[] = 'Examples of SPT products not in the POS: '.implode(', ', array_map(fn ($p) => ($p['sku'] ?? '?').' "'.($p['name'] ?? '').'"', array_slice(array_values($notInPos), 0, 5)));
        return ['lines' => $lines, 'rows' => $rows];
    }
}
