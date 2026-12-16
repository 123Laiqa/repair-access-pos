<?php

namespace App\Services;

use App\Services\SupplierCatalogue\{FakeSupplierFeed, SupplierFeed};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Supplier price lists, search across suppliers, and draft purchase orders from search results. */
class RaSupplierCatalogue
{
    public const STOCK = ['in_stock' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock', 'unknown' => 'Unknown'];

    public static function available(): bool
    {
        return (bool) config('ra_supplier_catalogue.enabled') && Schema::hasTable('ra_supplier_catalogue_items');
    }

    public static function feed(): ?SupplierFeed
    {
        return config('ra_supplier_catalogue.feed') === 'fake' ? new FakeSupplierFeed : null;
    }

    private static function fail(string $message): never
    {
        throw ValidationException::withMessages(['file' => $message]);
    }

    private static function money(string $v): ?int
    {
        $v = trim(str_replace(['£', ','], '', $v));
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $v)) return null;
        [$a, $b] = array_pad(explode('.', $v), 2, '');
        return (int) $a * 100 + (int) str_pad($b, 2, '0');
    }

    private static function stock(string $v): string
    {
        $v = strtolower(trim($v));
        if ($v === '') return 'unknown';
        if (ctype_digit($v)) return (int) $v === 0 ? 'out' : ((int) $v < 5 ? 'low' : 'in_stock');
        return match (true) {
            in_array($v, ['in stock', 'in_stock', 'yes', 'available'], true) => 'in_stock',
            in_array($v, ['low', 'low stock', 'limited'], true) => 'low',
            in_array($v, ['out', 'out of stock', 'no', 'out_of_stock', 'backorder'], true) => 'out',
            default => 'unknown',
        };
    }

    /**
     * Reads a CSV price list with a header row. Needs sku, name and cost (or price) columns; stock and compatible are optional.
     * @return array{rows: array, errors: array}
     */
    public static function parseCsv(string $path): array
    {
        $h = fopen($path, 'r');
        if (!$h) self::fail('The file could not be read.');
        $first = fgets($h);
        if ($first === false) self::fail('The file is empty.');
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $header = array_map(fn ($c) => strtolower(trim((string) $c)), str_getcsv($first));
        $find = function (array $names) use ($header) {
            foreach ($names as $n) { $i = array_search($n, $header, true); if ($i !== false) return $i; }
            return null;
        };
        $col = ['sku' => $find(['sku', 'supplier sku', 'part number', 'code']), 'name' => $find(['name', 'description', 'title']),
            'cost' => $find(['cost', 'price', 'unit price', 'trade price']), 'stock' => $find(['stock', 'availability', 'qty', 'quantity']),
            'compatible' => $find(['compatible', 'compatibility', 'model', 'models'])];
        if ($col['sku'] === null || $col['name'] === null || $col['cost'] === null) self::fail('The first row must name the columns: sku, name and cost (stock and compatible are optional).');
        $rows = []; $errors = []; $line = 1; $max = (int) config('ra_supplier_catalogue.max_rows', 20000);
        while (($r = fgetcsv($h)) !== false) {
            $line++;
            if ($r === [null] || implode('', $r) === '') continue;
            if (count($rows) >= $max) { $errors[] = "Only the first {$max} rows were read."; break; }
            $sku = trim((string) ($r[$col['sku']] ?? '')); $name = trim((string) ($r[$col['name']] ?? ''));
            $cost = self::money((string) ($r[$col['cost']] ?? ''));
            if ($sku === '' || mb_strlen($sku) > 100) { $errors[] = "Row {$line}: SKU missing or longer than 100 characters."; continue; }
            if ($name === '') { $errors[] = "Row {$line}: name missing."; continue; }
            if ($cost === null) { $errors[] = "Row {$line}: cost is not a price like 12.50."; continue; }
            if (isset($rows[$sku])) { $errors[] = "Row {$line}: SKU {$sku} appears twice; the later row is used."; }
            $rows[$sku] = ['supplier_sku' => $sku, 'name' => mb_substr($name, 0, 180), 'cost_pence' => $cost,
                'stock_status' => $col['stock'] !== null ? self::stock((string) ($r[$col['stock']] ?? '')) : 'unknown',
                'compatible' => $col['compatible'] !== null ? (mb_substr(trim((string) ($r[$col['compatible']] ?? '')), 0, 255) ?: null) : null];
        }
        fclose($h);
        return ['rows' => array_values($rows), 'errors' => $errors];
    }

    /** What applying these rows would do for one supplier. */
    public static function diff(int $shop, int $supplier, array $rows): array
    {
        $current = DB::table('ra_supplier_catalogue_items')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $supplier)->where('active', 1)
            ->get(['supplier_sku', 'cost_pence', 'name', 'stock_status'])->keyBy('supplier_sku');
        $added = 0; $updated = 0; $priceChanges = [];
        foreach ($rows as $r) {
            $c = $current[$r['supplier_sku']] ?? null;
            if (!$c) { $added++; continue; }
            if ((int) $c->cost_pence !== $r['cost_pence'] || $c->name !== $r['name'] || $c->stock_status !== $r['stock_status']) $updated++;
            if ((int) $c->cost_pence !== $r['cost_pence'] && count($priceChanges) < 20) $priceChanges[] = [$r['supplier_sku'], (int) $c->cost_pence, $r['cost_pence']];
        }
        $removed = $current->keys()->diff(array_column($rows, 'supplier_sku'))->count();
        return ['added' => $added, 'updated' => $updated, 'removed' => $removed, 'price_changes' => $priceChanges, 'sha256' => hash('sha256', json_encode($rows))];
    }

    /** Replaces one supplier's price list. Parts no longer listed are hidden, not deleted, so their product links are kept. */
    public static function apply(int $shop, int $supplier, array $rows, string $source, ?int $actor): array
    {
        return DB::transaction(function () use ($shop, $supplier, $rows, $source, $actor) {
            DB::table('ra_po_suppliers')->where('id', $supplier)->where('ra_shop_id', $shop)->lockForUpdate()->first() ?: self::fail('Supplier not found.');
            $d = self::diff($shop, $supplier, $rows);
            foreach (array_chunk($rows, 500) as $chunk) {
                foreach ($chunk as $r) {
                    DB::table('ra_supplier_catalogue_items')->updateOrInsert(['ra_shop_id' => $shop, 'ra_po_supplier_id' => $supplier, 'supplier_sku' => $r['supplier_sku']],
                        ['name' => $r['name'], 'cost_pence' => $r['cost_pence'], 'stock_status' => $r['stock_status'], 'compatible' => $r['compatible'] ?? null,
                            'active' => true, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
            DB::table('ra_supplier_catalogue_items')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $supplier)
                ->whereNotIn('supplier_sku', array_column($rows, 'supplier_sku') ?: [''])->update(['active' => false, 'updated_at' => now()]);
            DB::table('ra_supplier_catalogue_imports')->insert(['ra_shop_id' => $shop, 'ra_po_supplier_id' => $supplier, 'source' => $source, 'sha256' => $d['sha256'],
                'added' => $d['added'], 'updated' => $d['updated'], 'removed' => $d['removed'], 'applied_by' => $actor, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'supplier_catalogue.updated',
                'details' => json_encode(['supplier' => $supplier, 'source' => $source] + array_intersect_key($d, array_flip(['added', 'updated', 'removed']))), 'created_at' => now(), 'updated_at' => now()]);
            return $d;
        });
    }

    public static function search(int $shop, string $q, int $limit = 50)
    {
        $q = trim($q);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        return DB::table('ra_supplier_catalogue_items as i')->join('ra_po_suppliers as s', 's.id', '=', 'i.ra_po_supplier_id')
            ->leftJoin('ra_products as p', fn ($j) => $j->on('p.id', '=', 'i.ra_product_id')->where('p.ra_shop_id', $shop))
            ->where('i.ra_shop_id', $shop)->where('i.active', 1)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('i.name', 'like', $like)->orWhere('i.supplier_sku', 'like', $like)->orWhere('i.compatible', 'like', $like)))
            ->orderByRaw("CASE i.stock_status WHEN 'out' THEN 1 ELSE 0 END")->orderBy('i.name')->orderBy('i.cost_pence')
            ->limit($limit)->get(['i.*', 's.name as supplier_name', 'p.name as product_name', 'p.sku as product_sku']);
    }

    /** The shop's product for a catalogue item: the linked one, one with the same SKU or barcode, or a new product. */
    private static function productFor(int $shop, object $item, int $actor): array
    {
        if ($item->ra_product_id && ($p = DB::table('ra_products')->where('id', $item->ra_product_id)->where('ra_shop_id', $shop)->where('is_active', 1)->first())) return [$p, false];
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where('serialized', 0)
            ->where(fn ($q) => $q->where('sku', $item->supplier_sku)->orWhere('barcode', $item->supplier_sku))->first();
        $created = false;
        if (!$p) {
            $sku = DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $item->supplier_sku)->exists()
                ? mb_substr('S'.$item->ra_po_supplier_id.'-'.$item->supplier_sku, 0, 100) : $item->supplier_sku;
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'sku' => $sku, 'name' => $item->name, 'category' => 'Parts',
                'price_pence' => 0, 'cost_pence' => $item->cost_pence, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $p = DB::table('ra_products')->where('id', $id)->first();
            $created = true;
        }
        DB::table('ra_supplier_catalogue_items')->where('id', $item->id)->update(['ra_product_id' => $p->id, 'updated_at' => now()]);
        return [$p, $created];
    }

    /**
     * Creates one draft purchase order per supplier from chosen items. Draft only: nothing is sent and no stock changes.
     * @param array<int,int> $picks item id => quantity
     * @return array<int> purchase order ids
     */
    public static function draftOrders(int $shop, int $branch, array $picks, int $actor): array
    {
        $picks = array_filter($picks, fn ($q) => (int) $q > 0);
        if (!$picks) throw ValidationException::withMessages(['items' => 'Choose at least one part and a quantity.']);
        return DB::transaction(function () use ($shop, $branch, $picks, $actor) {
            $items = DB::table('ra_supplier_catalogue_items')->where('ra_shop_id', $shop)->where('active', 1)->whereIn('id', array_keys($picks))->get();
            if ($items->count() !== count($picks)) throw ValidationException::withMessages(['items' => 'A chosen part is no longer in the price list. Search again.']);
            $orders = []; $newProducts = 0;
            foreach ($items->groupBy('ra_po_supplier_id') as $supplier => $group) {
                $po = DB::table('ra_purchase_orders')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_po_supplier_id' => $supplier,
                    'created_by' => $actor, 'status' => 'draft', 'reference' => 'TMP-'.bin2hex(random_bytes(12)), 'notes' => 'Created from the supplier catalogue.',
                    'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_purchase_orders')->where('id', $po)->update(['reference' => 'PO-'.str_pad((string) $po, 6, '0', STR_PAD_LEFT)]);
                foreach ($group as $item) {
                    [$p, $created] = self::productFor($shop, $item, $actor);
                    $newProducts += (int) $created;
                    DB::table('ra_purchase_order_lines')->insert(['ra_purchase_order_id' => $po, 'ra_product_id' => $p->id, 'product_name' => $p->name, 'sku' => $p->sku,
                        'quantity' => min(100000, (int) $picks[$item->id]), 'unit_cost_pence' => $item->cost_pence, 'vat_bps' => $p->vat_bps ?? 2000,
                        'created_at' => now(), 'updated_at' => now()]);
                }
                DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => 'po.created',
                    'details' => json_encode(['po_id' => $po, 'from' => 'supplier_catalogue']), 'created_at' => now(), 'updated_at' => now()]);
                $orders[] = $po;
            }
            return ['orders' => $orders, 'new_products' => $newProducts];
        });
    }
}
