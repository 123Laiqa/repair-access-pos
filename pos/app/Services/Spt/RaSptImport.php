<?php

namespace App\Services\Spt;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Copies SPT Manchester's catalogue, stock, price lists, prices and app customers into the shop's own POS records
 * (owner, 18 Dec 2026: the POS becomes the central record; SPT admin and the apps keep working untouched).
 *
 * Three steps, nothing written to SPT:
 *   preview()  reads SPT and the POS, works out what would be created or linked, and saves that exact plan with its
 *              fingerprint. Read-only for the POS.
 *   apply()    writes exactly the saved plan the owner approved (same fingerprint), in one transaction. Records that
 *              already exist in the POS (same SKU, same model, same customer email) are linked, never overwritten.
 *              Every copied record gets a link (ra_switch_links, source "spt") so it is never copied twice.
 *   undo()     removes what one copy created, as long as nothing has used it since (no sales, repairs or stock moves).
 */
class RaSptImport
{
    public const SOURCE = 'spt';
    // Plurals too: SPT's device lines are named "iPads", "Honor Pads", "Macbook" (dry run, 19 Dec).
    private const TYPES = ['Tablet' => '/\b(ipads?|tabs?|tablets?|pads?)\b/i', 'Watch' => '/\bwatch(es)?\b/i', 'Laptop' => '/\b(macbooks?|laptops?|notebooks?|chromebooks?)\b/i', 'Games console' => '/\b(switch|playstation|xbox|consoles?)\b/i'];

    public function __construct(private RaSptDashboard $spt) {}

    public static function typeFor(string $device): string
    {
        foreach (self::TYPES as $type => $re) if (preg_match($re, $device)) return $type;
        return 'Phone';
    }

    private static function path(int $shop): string
    {
        return "spt-import/shop-$shop-preview.json";
    }

    private static function linked(int $shop, string $kind): array
    {
        return DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', self::SOURCE)->where('kind', $kind)->pluck('local_id', 'source_id')->all();
    }

    private static function pence($v): ?int
    {
        return is_numeric($v) && (float) $v >= 0 && (float) $v <= 100000 ? (int) round((float) $v * 100) : null;
    }

    private static function id($v): ?string
    {
        $v = is_array($v) ? ($v['_id'] ?? null) : $v;
        return is_string($v) && preg_match('/^[a-f0-9]{24}$/', $v) ? $v : null;
    }

    /** The saved plan, or null. */
    public function saved(int $shop): ?array
    {
        $raw = Storage::disk('local')->exists(self::path($shop)) ? Storage::disk('local')->get(self::path($shop)) : null;
        $plan = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($plan) && hash('sha256', json_encode($plan['rows'])) === ($plan['sha'] ?? null) ? $plan : null;
    }

    /** Reads SPT and the POS and saves the plan. Read-only for the POS. */
    public function preview(int $shop): array
    {
        $brands = $this->spt->all('/brands');
        $devices = $this->spt->all('/devices');
        $models = $this->spt->all('/models');
        $products = $this->spt->all('/products');
        $lists = $this->spt->all('/price-lists');
        $prices = $this->spt->allPrices();
        $customers = $this->spt->all('/customers', true);
        $verifications = $this->spt->all('/verification');

        $rows = ['types' => [], 'brands' => [], 'series' => [], 'models' => [], 'price_lists' => [], 'products' => [], 'prices' => [], 'customers' => []];
        $brandName = collect($brands)->mapWithKeys(fn ($b) => [self::id($b) => trim((string) ($b['name'] ?? ''))])->filter()->all();
        $deviceRow = collect($devices)->keyBy(fn ($d) => self::id($d))->all();

        // Device type comes from the SPT device line (iPhone -> Phone, iPad -> Tablet...), as SPT has no device types.
        $typeOf = fn (?string $deviceId) => self::typeFor((string) ($deviceRow[$deviceId]['name'] ?? ''));
        $posTypes = DB::table('ra_device_types')->where('ra_shop_id', $shop)->pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id])->all();
        $posBrands = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->get(['id', 'device_type_id', 'name']);
        $posModels = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->get(['id', 'device_type', 'brand', 'model'])
            ->mapWithKeys(fn ($m) => [mb_strtolower($m->device_type.'|'.$m->brand.'|'.$m->model) => $m->id])->all();
        $links = ['model' => self::linked($shop, 'model'), 'product' => self::linked($shop, 'product'), 'customer' => self::linked($shop, 'customer'), 'price_list' => self::linked($shop, 'price_list')];

        $needTypes = []; $needBrands = []; $needSeries = [];
        foreach ($models as $m) {
            $mid = self::id($m); $bid = self::id($m['brand'] ?? null); $did = self::id($m['device'] ?? null);
            $name = trim((string) ($m['name'] ?? ''));
            if (!$mid) continue;
            $brand = $brandName[$bid] ?? '';
            $series = trim((string) ($deviceRow[$did]['name'] ?? ''));
            $type = $typeOf($did);
            $row = ['source_id' => $mid, 'type' => $type, 'brand' => $brand, 'series' => $series, 'name' => mb_substr($name, 0, 150), 'active' => ($m['isActive'] ?? true) !== false];
            if ($name === '' || $brand === '') { $rows['models'][] = $row + ['action' => 'skip', 'reason' => 'missing name or brand']; continue; }
            if (isset($links['model'][$mid])) { $rows['models'][] = $row + ['action' => 'already', 'local_id' => $links['model'][$mid]]; continue; }
            $existing = $posModels[mb_strtolower("$type|$brand|$name")] ?? null;
            $rows['models'][] = $row + ($existing ? ['action' => 'link', 'local_id' => $existing] : ['action' => 'create']);
            if (!$existing) {
                $needTypes[$type] = true; $needBrands["$type|$brand"] = [$type, $brand];
                if ($series !== '') $needSeries["$type|$brand|$series"] = [$type, $brand, $series];
            }
        }
        foreach (array_keys($needTypes) as $t) $rows['types'][] = ['name' => $t, 'action' => isset($posTypes[mb_strtolower($t)]) ? 'exists' : 'create'];
        foreach ($needBrands as [$t, $b]) {
            $have = isset($posTypes[mb_strtolower($t)]) && $posBrands->contains(fn ($r) => (int) $r->device_type_id === (int) $posTypes[mb_strtolower($t)] && mb_strtolower($r->name) === mb_strtolower($b));
            $rows['brands'][] = ['type' => $t, 'name' => $b, 'action' => $have ? 'exists' : 'create'];
        }
        foreach ($needSeries as [$t, $b, $sname]) $rows['series'][] = ['type' => $t, 'brand' => $b, 'name' => mb_substr($sname, 0, 100), 'action' => 'create_if_missing'];

        $posListNames = DB::table('ra_price_lists')->where('ra_shop_id', $shop)->pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id])->all();
        $websiteList = null;
        foreach ($lists as $l) {
            $lid = self::id($l); if (!$lid) continue;
            if (!empty($l['isDefaultForWebsite'])) $websiteList = $lid;
            $name = mb_substr(trim((string) ($l['name'] ?? 'Price list')), 0, 80);
            $row = ['source_id' => $lid, 'name' => $name, 'active' => ($l['isActive'] ?? true) !== false];
            $rows['price_lists'][] = $row + (isset($links['price_list'][$lid]) ? ['action' => 'already', 'local_id' => $links['price_list'][$lid]]
                : (isset($posListNames[mb_strtolower($name)]) ? ['action' => 'link', 'local_id' => $posListNames[mb_strtolower($name)]] : ['action' => 'create']));
        }

        $posSkus = DB::table('ra_products')->where('ra_shop_id', $shop)->pluck('id', 'sku')->mapWithKeys(fn ($id, $s) => [mb_strtolower($s) => $id])->all();
        $seen = [];
        foreach ($products as $p) {
            $pid = self::id($p); if (!$pid) continue;
            $sku = mb_substr(trim((string) ($p['sku'] ?? '')), 0, 100);
            $own = $prices[$pid] ?? [];
            $web = fn ($lid) => $own[$lid]['web'] ?? $own[$lid]['app'] ?? null;
            $retail = $websiteList ? $web($websiteList) : null;
            if ($retail === null) foreach ($own as $lid => $_) { $retail = $web($lid); if ($retail !== null) break; }
            $row = ['source_id' => $pid, 'sku' => $sku, 'name' => mb_substr(trim((string) ($p['name'] ?? '')), 0, 180), 'category' => ucfirst((string) ($p['category'] ?? '')),
                'model' => self::id($p['model'] ?? null), 'brand' => trim((string) Arr::get($p, 'brand.name', '')), 'stock' => max(0, (int) ($p['stock'] ?? 0)),
                'active' => ($p['isActive'] ?? true) !== false, 'price_pence' => self::pence($retail) ?? 0];
            if ($sku === '' || $row['name'] === '') { $rows['products'][] = $row + ['action' => 'skip', 'reason' => 'missing SKU or name']; continue; }
            if (isset($links['product'][$pid])) { $rows['products'][] = $row + ['action' => 'already', 'local_id' => $links['product'][$pid]]; continue; }
            if (isset($seen[mb_strtolower($sku)])) { $rows['products'][] = $row + ['action' => 'skip', 'reason' => 'SKU used twice in SPT']; continue; }
            $seen[mb_strtolower($sku)] = true;
            $existing = $posSkus[mb_strtolower($sku)] ?? null;
            $rows['products'][] = $row + ($existing ? ['action' => 'link', 'local_id' => $existing, 'reason' => 'same SKU already in the POS: kept as it is']
                : ['action' => 'create'] + ($retail === null ? ['reason' => 'no price set in SPT: copied at £0.00'] : []));
            foreach ($own as $lid => $ch) {
                $v = self::pence($ch['web'] ?? $ch['app'] ?? null);
                if ($v !== null) $rows['prices'][] = ['product' => $pid, 'list' => $lid, 'price_pence' => $v];
            }
        }

        $business = collect($verifications)->filter(fn ($v) => self::id($v['userId'] ?? null))->keyBy(fn ($v) => self::id($v['userId']))->all();
        $posEmails = DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNotNull('email')->pluck('id', 'email')->mapWithKeys(fn ($id, $e) => [mb_strtolower($e) => $id])->all();
        foreach ($customers as $c) {
            $cid = self::id($c); if (!$cid) continue;
            $v = $business[$cid] ?? [];
            $email = mb_strtolower(trim((string) ($c['email'] ?? '')));
            $addr = implode(', ', array_filter([Arr::get($v, 'address.streetAddress'), Arr::get($v, 'address.town'), Arr::get($v, 'address.state'), $v['postcode'] ?? null], fn ($x) => is_string($x) && trim($x) !== ''));
            $notes = array_filter([
                !empty($v['businessName']) ? 'Business: '.$v['businessName'] : null,
                !empty($v['businessType']) ? 'Type: '.$v['businessType'] : null,
                'SPT app customer ('.($c['verificationStatus'] ?? 'not_submitted').')',
                in_array($c['discountType'] ?? 'none', ['percentage', 'fixed'], true) && (float) ($c['discountValue'] ?? 0) > 0 ? 'SPT discount: '.(($c['discountType'] === 'percentage') ? $c['discountValue'].'%' : '£'.$c['discountValue']) : null,
                ($c['isActive'] ?? true) === false ? 'Suspended in SPT' : null,
            ]);
            $row = ['source_id' => $cid, 'name' => mb_substr(trim((string) ($c['name'] ?? $v['ownerName'] ?? '')), 0, 160), 'email' => $email !== '' ? mb_substr($email, 0, 190) : null,
                'phone' => is_scalar($c['phone'] ?? null) && trim((string) $c['phone']) !== '' ? mb_substr(trim((string) $c['phone']), 0, 40) : (is_scalar($v['contact'] ?? null) ? mb_substr((string) $v['contact'], 0, 40) : null),
                'address' => $addr !== '' ? mb_substr($addr, 0, 500) : null, 'notes' => implode('. ', $notes), 'list' => self::id($c['priceListId'] ?? null) ?? self::id($v['priceListId'] ?? null)];
            if ($row['name'] === '') { $rows['customers'][] = $row + ['action' => 'skip', 'reason' => 'no name']; continue; }
            if (isset($links['customer'][$cid])) { $rows['customers'][] = $row + ['action' => 'already', 'local_id' => $links['customer'][$cid]]; continue; }
            $existing = $email !== '' ? ($posEmails[$email] ?? null) : null;
            $rows['customers'][] = $row + ($existing ? ['action' => 'link', 'local_id' => $existing, 'reason' => 'same email already in the POS: kept as it is'] : ['action' => 'create']);
        }

        $plan = ['shop' => $shop, 'made_at' => now()->toIso8601String(), 'rows' => $rows, 'sha' => hash('sha256', json_encode($rows))];
        Storage::disk('local')->put(self::path($shop), json_encode($plan));
        return $plan;
    }

    /** Counts per kind and action, for the preview page and the operator check. */
    public static function summary(array $plan): array
    {
        $out = [];
        foreach ($plan['rows'] as $kind => $list) foreach ($list as $r) { $a = $r['action'] ?? 'create'; $out[$kind][$a] = ($out[$kind][$a] ?? 0) + 1; }
        $out['stock_units'] = array_sum(array_map(fn ($r) => $r['action'] === 'create' ? $r['stock'] : 0, $plan['rows']['products']));
        return $out;
    }

    /** Writes exactly the approved plan. Returns [ok, message]. */
    public function apply(int $shop, int $actor, string $sha): array
    {
        $plan = $this->saved($shop);
        if (!$plan || !hash_equals($plan['sha'], $sha) || (int) $plan['shop'] !== $shop) return [false, 'That preview is no longer the latest one. Make a new preview, check it, then approve it.'];
        $branch = (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', true)->orderBy('id')->value('id');
        if (!$branch) return [false, 'The shop has no active branch to hold the stock.'];
        $now = now();
        $made = ['types' => [], 'brands' => [], 'series' => [], 'models' => [], 'price_lists' => [], 'products' => [], 'customers' => [], 'links' => []];
        $counts = DB::transaction(function () use ($plan, $shop, $actor, $branch, $now, &$made) {
            $link = function (string $kind, string $sourceId, int $localId) use ($shop, $now, &$made) {
                $made['links'][] = DB::table('ra_switch_links')->insertGetId(['ra_shop_id' => $shop, 'source_system' => self::SOURCE, 'kind' => $kind, 'source_id' => $sourceId, 'local_id' => $localId, 'created_at' => $now, 'updated_at' => $now]);
            };
            $already = fn (string $kind, string $sourceId) => DB::table('ra_switch_links')->where('ra_shop_id', $shop)->where('source_system', self::SOURCE)->where('kind', $kind)->where('source_id', $sourceId)->lockForUpdate()->exists();
            $c = ['models' => 0, 'products' => 0, 'stock_units' => 0, 'prices' => 0, 'customers' => 0, 'linked' => 0];

            $typeId = function (string $name) use ($shop, $now, &$made) {
                $id = DB::table('ra_device_types')->where('ra_shop_id', $shop)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
                if ($id) return (int) $id;
                $id = DB::table('ra_device_types')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
                $made['types'][] = $id; return (int) $id;
            };
            $brandId = function (int $type, string $name) use ($shop, $now, &$made) {
                $id = DB::table('ra_device_brands')->where('ra_shop_id', $shop)->where('device_type_id', $type)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
                if ($id) return (int) $id;
                $id = DB::table('ra_device_brands')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $type, 'name' => mb_substr($name, 0, 100), 'created_at' => $now, 'updated_at' => $now]);
                $made['brands'][] = $id; return (int) $id;
            };
            $seriesId = function (int $brand, string $name) use ($shop, &$made) {
                if ($name === '' || !Schema::hasTable('ra_device_series')) return null;
                $id = DB::table('ra_device_series')->where('ra_shop_id', $shop)->where('device_brand_id', $brand)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');
                if ($id) return (int) $id;
                $id = DB::table('ra_device_series')->insertGetId(['ra_shop_id' => $shop, 'device_brand_id' => $brand, 'name' => $name]);
                $made['series'][] = $id; return (int) $id;
            };

            $modelLocal = [];
            foreach ($plan['rows']['models'] as $m) {
                if (in_array($m['action'], ['skip'], true)) continue;
                if ($m['action'] === 'already') { $modelLocal[$m['source_id']] = (int) $m['local_id']; continue; }
                if ($already('model', $m['source_id'])) continue;
                if ($m['action'] === 'link') { $id = (int) $m['local_id']; $c['linked']++; }
                else {
                    $t = $typeId($m['type']); $b = $brandId($t, $m['brand']);
                    $id = (int) (DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->where('device_type_id', $t)->where('brand', $m['brand'])->where('model', $m['name'])->value('id')
                        ?: DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $shop, 'device_type_id' => $t, 'device_brand_id' => $b, 'series_id' => $seriesId($b, $m['series']),
                            'category_id' => null, 'device_type' => $m['type'], 'brand' => $m['brand'], 'model' => $m['name'], 'active' => $m['active'], 'created_at' => $now, 'updated_at' => $now]));
                    $made['models'][] = $id; $c['models']++;
                }
                $modelLocal[$m['source_id']] = $id; $link('model', $m['source_id'], $id);
            }

            $listLocal = [];
            foreach ($plan['rows']['price_lists'] as $l) {
                if ($l['action'] === 'already') { $listLocal[$l['source_id']] = (int) $l['local_id']; continue; }
                if ($already('price_list', $l['source_id'])) continue;
                if ($l['action'] === 'link') $id = (int) $l['local_id'];
                else {
                    $id = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $shop, 'name' => $l['name'], 'basis' => 'retail', 'adjust_bps' => 0, 'rounding' => 'none',
                        'external_ref' => 'spt:'.$l['source_id'], 'active' => $l['active'], 'created_by' => $actor, 'created_at' => $now, 'updated_at' => $now]);
                    $made['price_lists'][] = $id;
                }
                $listLocal[$l['source_id']] = (int) $id; $link('price_list', $l['source_id'], (int) $id);
            }

            $productLocal = [];
            $hasLine = Schema::hasColumn('ra_products', 'product_line');
            foreach ($plan['rows']['products'] as $p) {
                if ($p['action'] === 'skip') continue;
                if ($p['action'] === 'already') { $productLocal[$p['source_id']] = (int) $p['local_id']; continue; }
                if ($already('product', $p['source_id'])) continue;
                if ($p['action'] === 'link') { $id = (int) $p['local_id']; $c['linked']++; }
                else {
                    if (DB::table('ra_products')->where('ra_shop_id', $shop)->whereRaw('LOWER(sku) = ?', [mb_strtolower($p['sku'])])->exists()) continue; // made in the POS since the preview
                    $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $p['sku'], 'name' => $p['name'], 'category' => $p['category'] ?: null, 'barcode' => null,
                        'price_pence' => $p['price_pence'], 'cost_pence' => 0, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => $p['active'], 'publish_website' => false,
                        'created_at' => $now, 'updated_at' => $now] + ($hasLine ? ['product_line' => 'part'] : []));
                    DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'quantity' => $p['stock'], 'created_at' => $now, 'updated_at' => $now]);
                    if ($p['stock'] > 0) {
                        DB::table('ra_stock_movements')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'user_id' => $actor,
                            'quantity_change' => $p['stock'], 'reason' => 'spt_import_opening', 'created_at' => $now, 'updated_at' => $now]);
                        $c['stock_units'] += $p['stock'];
                    }
                    if (Schema::hasTable('ra_catalog_product_details')) {
                        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'category_id' => null, 'device_id' => $modelLocal[$p['model']] ?? null,
                            'channel' => 'parts', 'brand' => $p['brand'] !== '' ? mb_substr($p['brand'], 0, 100) : null, 'created_at' => $now, 'updated_at' => $now]);
                    }
                    $made['products'][] = $id; $c['products']++;
                }
                $productLocal[$p['source_id']] = $id; $link('product', $p['source_id'], $id);
            }

            foreach ($plan['rows']['prices'] as $pr) {
                $pid = $productLocal[$pr['product']] ?? null; $lid = $listLocal[$pr['list']] ?? null;
                if (!$pid || !$lid || !in_array($pid, $made['products'], true)) continue; // prices only for products this copy created
                DB::table('ra_price_list_items')->updateOrInsert(['price_list_id' => $lid, 'ra_product_id' => $pid], ['ra_shop_id' => $shop, 'price_pence' => $pr['price_pence'], 'created_at' => $now, 'updated_at' => $now]);
                $c['prices']++;
            }

            $hasSource = Schema::hasColumn('ra_customers', 'first_source');
            $hasList = Schema::hasColumn('ra_customers', 'price_list_id');
            $hasAddress = Schema::hasColumn('ra_customers', 'address');
            foreach ($plan['rows']['customers'] as $cu) {
                if (in_array($cu['action'], ['skip', 'already'], true) || $already('customer', $cu['source_id'])) continue;
                if ($cu['action'] === 'link') { $id = (int) $cu['local_id']; $c['linked']++; }
                else {
                    $id = (int) DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop, 'name' => $cu['name'], 'email' => $cu['email'], 'phone' => $cu['phone'], 'notes' => $cu['notes'],
                        'created_at' => $now, 'updated_at' => $now]
                        + ($hasAddress ? ['address' => $cu['address']] : [])
                        + ($hasList ? ['price_list_id' => $cu['list'] ? ($listLocal[$cu['list']] ?? null) : null] : [])
                        + ($hasSource ? ['first_source' => 'app', 'first_source_recorded_at' => $now] : []));
                    $made['customers'][] = $id; $c['customers']++;
                }
                $link('customer', $cu['source_id'], $id);
            }

            // Starting point for the two-way sync: what both sides held when the owner approved the copy.
            if (Schema::hasTable('ra_spt_sync_state')) {
                $listIds = array_column($plan['rows']['price_lists'], 'source_id');
                $byProduct = [];
                foreach ($plan['rows']['prices'] as $pr) $byProduct[$pr['product']][$pr['list']] = $pr['price_pence'];
                foreach ($plan['rows']['products'] as $p) {
                    $local = $productLocal[$p['source_id']] ?? null;
                    if (!$local || !in_array($local, $made['products'], true)) continue;
                    DB::table('ra_spt_sync_state')->insertOrIgnore(['ra_shop_id' => $shop, 'ra_product_id' => $local, 'spt_id' => $p['source_id'], 'stock' => $p['stock'],
                        'fields' => json_encode(['name' => $p['name'], 'sku' => $p['sku'], 'active' => $p['active']]),
                        'prices' => json_encode(array_combine($listIds, array_map(fn ($l) => $byProduct[$p['source_id']][$l] ?? null, $listIds)) ?: []),
                        'status' => 'ok', 'synced_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
                }
            }

            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'spt.import_applied',
                'details' => json_encode(['sha' => $plan['sha'], 'counts' => $c, 'made' => $made]), 'created_at' => $now, 'updated_at' => $now]);
            return $c;
        });
        Storage::disk('local')->delete(self::path($shop));
        return [true, sprintf('Copied from SPT: %d models, %d products (%d units in stock), %d prices, %d customers; %d existing records linked.',
            $counts['models'], $counts['products'], $counts['stock_units'], $counts['prices'], $counts['customers'], $counts['linked'])];
    }

    /** Last applied copy for the shop, if any. */
    public static function lastCopy(int $shop): ?object
    {
        return DB::table('ra_audit_logs')->where('ra_shop_id', $shop)->where('action', 'spt.import_applied')->orderByDesc('id')->first();
    }

    /** Removes what the last copy created, if nothing has used it since. All or nothing. */
    public function undo(int $shop, int $actor): array
    {
        $copy = self::lastCopy($shop);
        $made = $copy ? (json_decode($copy->details, true)['made'] ?? null) : null;
        if (!is_array($made)) return [false, 'There is no copy from SPT to undo.'];
        $products = $made['products'] ?? []; $customers = $made['customers'] ?? []; $models = $made['models'] ?? [];
        $used = DB::table('ra_stock_movements')->whereIn('ra_product_id', $products)->where('reason', '!=', 'spt_import_opening')->exists()
            || (Schema::hasTable('ra_spt_sync_state') && DB::table('ra_spt_sync_state')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $products)->whereColumn('synced_at', '>', 'created_at')->exists())
            || (Schema::hasTable('ra_sale_lines') && DB::table('ra_sale_lines')->whereIn('ra_product_id', $products)->exists())
            || (Schema::hasTable('ra_sales') && Schema::hasColumn('ra_sales', 'ra_customer_id') && DB::table('ra_sales')->whereIn('ra_customer_id', $customers)->exists())
            || (Schema::hasTable('ra_repairs') && Schema::hasColumn('ra_repairs', 'ra_customer_id') && DB::table('ra_repairs')->whereIn('ra_customer_id', $customers)->exists())
            || (Schema::hasTable('ra_repair_services') && DB::table('ra_repair_services')->whereIn('device_id', $models)->exists());
        if ($used) return [false, 'Some copied records have been used since (sales, repairs or stock changes), so the copy was kept. Remove single records by hand if needed.'];
        DB::transaction(function () use ($shop, $actor, $made, $products, $customers, $models, $copy) {
            DB::table('ra_switch_links')->where('ra_shop_id', $shop)->whereIn('id', $made['links'] ?? [])->delete();
            if (Schema::hasTable('ra_spt_sync_state')) DB::table('ra_spt_sync_state')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $products)->delete();
            DB::table('ra_price_list_items')->whereIn('ra_product_id', $products)->delete();
            if (Schema::hasTable('ra_catalog_product_details')) DB::table('ra_catalog_product_details')->whereIn('product_id', $products)->delete();
            DB::table('ra_stock_movements')->whereIn('ra_product_id', $products)->delete();
            DB::table('ra_stocks')->whereIn('ra_product_id', $products)->delete();
            DB::table('ra_products')->where('ra_shop_id', $shop)->whereIn('id', $products)->delete();
            DB::table('ra_customers')->where('ra_shop_id', $shop)->whereIn('id', $customers)->delete();
            DB::table('ra_price_lists')->where('ra_shop_id', $shop)->whereIn('id', $made['price_lists'] ?? [])->delete();
            DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereIn('id', $models)->delete();
            if (Schema::hasTable('ra_device_series')) DB::table('ra_device_series')->where('ra_shop_id', $shop)->whereIn('id', $made['series'] ?? [])->delete();
            DB::table('ra_device_brands')->where('ra_shop_id', $shop)->whereIn('id', $made['brands'] ?? [])->delete();
            DB::table('ra_device_types')->where('ra_shop_id', $shop)->whereIn('id', $made['types'] ?? [])->delete();
            DB::table('ra_audit_logs')->where('id', $copy->id)->update(['action' => 'spt.import_undone', 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $actor, 'action' => 'spt.import_undo', 'details' => json_encode(['copy' => $copy->id]), 'created_at' => now(), 'updated_at' => now()]);
        });
        return [true, 'The copy from SPT was removed from the POS. SPT itself was not changed.'];
    }
}
