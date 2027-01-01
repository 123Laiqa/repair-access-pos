<?php

namespace App\Services\Phones;

use App\Services\DevicePrices\RaDevicePriceSheet as Devices;
use App\Services\Prices\RaPriceStock;
use App\Services\RaStockCount;
use App\Services\Reports\RaSaleCosts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * Stock in by IMEI: every row is checked first, then all of them are saved or none. Stock itself always goes through RaStockCount,
 * so the till, website and stock pages see the same numbers. Cost, supplier, own price and extra info sit beside each IMEI.
 */
final class PhoneStock
{
    /** field => [heading on our file, other headings we understand] */
    public const FIELDS = [
        'type' => ['Type', ['category', 'device type', 'product type']],
        'make' => ['Make', ['manufacturer', 'brand']],
        'model' => ['Model', ['model name', 'item', 'product', 'description']],
        'capacity' => ['Capacity', ['storage', 'size', 'gb', 'memory']],
        'cpu' => ['Processor', ['cpu', 'chip']],
        'ram' => ['Memory', ['ram']],
        'screen' => ['Screen', ['screen size', 'display']],
        'year' => ['Year', ['release year', 'model year']],
        'grade' => ['Grade', ['condition', 'grading']],
        'colour' => ['Colour', ['color']],
        'imei' => ['IMEI', ['imei/serial', 'imei or serial', 'imei 1', 'imei1', 'serial', 'serial number', 'serial no', 'imei number']],
        'purchase' => ['Purchase price', ['cost', 'cost price', 'buy price', 'purchase', 'unit cost', 'rate']],
        'sale' => ['Sale price', ['sell price', 'selling price', 'price', 'retail price']],
        'info' => ['Extra info', ['info', 'notes', 'note', 'comments', 'extra']],
        'tax' => ['Tax', ['tax category', 'vat type', 'tax type', 'vat']],
        'quantity' => ['Quantity', ['qty', 'count', 'units']],
    ];
    public const SUPPLIER_TYPES = ['eligible_margin_dealer' => 'A dealer who sold them under the margin scheme', 'non_vat_registered_business' => 'A business that is not VAT registered', 'private_individual' => 'Private people'];

    // ---------------------------------------------------------------- reading what was typed or uploaded

    /** @return list<array<string, string>> */
    public static function fromFile(array $headings, array $rows): array
    {
        $at = [];
        $norm = fn ($s) => trim(preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower((string) $s)));
        foreach (self::FIELDS as $f => [$name, $also]) foreach ([$name, ...$also] as $want) {
            foreach ($headings as $i => $h) if (!in_array($i, $at, true) && $norm($h) === $norm($want)) { $at[$f] = $i; continue 3; }
        }
        foreach (['make' => 'Make', 'model' => 'Model', 'imei' => 'IMEI'] as $f => $n) if (!isset($at[$f])) PhoneTrade::no("The file needs a column called $n. Download our example to see the headings.", 'file');
        return array_map(fn ($r) => array_map(fn ($i) => PhoneTrade::clean($r[$i] ?? '', 300), $at), $rows);
    }

    /**
     * Accessories typed on a form as n (a name, or "name · #id" from the list), q, p (each) and s (sale price). Empty rows are left out.
     * @return list<array{product_id: int, name: string, quantity: int, each: ?int, sale: int}>
     */
    public static function things(array $in, string $what = 'what you give', bool $need = true): array
    {
        $out = [];
        foreach (array_values($in) as $n => $x) {
            $name = PhoneTrade::clean($x['n'] ?? '', 200);
            if ($name === '') continue;
            $id = preg_match('/^(.*) · #(\d+)$/u', $name, $m) ? (int) $m[2] : 0;
            $each = PhoneTrade::pence($x['p'] ?? '', $what, 'items');
            if ($each === null && $need) PhoneTrade::no('Accessory '.($n + 1).': Type '.$what.' for it. Nothing was saved.', 'items');
            $out[] = ['product_id' => $id, 'name' => mb_substr($id ? trim($m[1]) : $name, 0, 180), 'quantity' => max(1, (int) ($x['q'] ?? 1)), 'each' => $each, 'sale' => PhoneTrade::pence($x['s'] ?? '', 'the sale price', 'items') ?? 0];
        }
        return $out;
    }
    public const THINGS = ['items' => 'nullable|array|max:50', 'items.*' => 'array', 'items.*.n' => 'nullable|string|max:200', 'items.*.q' => 'nullable|integer|min:1|max:10000', 'items.*.p' => 'nullable|string|max:20', 'items.*.s' => 'nullable|string|max:20'];

    /** Accessories to pick from on a form. */
    public static function shelf(int $shop): \Illuminate\Support\Collection
    {
        return DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 0)->where('is_active', 1)->where('sku', 'not like', 'RA-%')->orderBy('name')->limit(3000)->get(['id', 'name', 'cost_pence']);
    }

    /** A row without an IMEI that is an accessory: it says so, or it has a quantity. */
    private static function loose(array $r): bool
    {
        $type = (string) ($r['type'] ?? '');
        if (trim((string) ($r['imei'] ?? '')) !== '') return false;
        if (preg_match('/\b(accessor(y|ies)|cases?|covers?|chargers?|cables?|adapters?|protectors?|headphones?)\b/i', $type)) return true;
        // A phone, tablet or laptop whose IMEI was left out is a mistake to fix, whatever its quantity says.
        return trim((string) ($r['quantity'] ?? '')) !== '' && !preg_match('/phone|tablet|ipad|laptop|computer|macbook|desktop|watch|console/i', $type);
    }

    /**
     * A file's rows as phones and accessories. A mistake in an accessory stops the file and names its row.
     * @return array{0: list<array>, 1: list<array>}
     */
    public static function split(array $rows): array
    {
        $phones = $items = [];
        foreach (array_values($rows) as $n => $r) {
            if (!self::loose($r)) { $phones[] = $r; continue; }
            $at = 'Row '.($n + 2).' of the file: '; // the headings are row 1
            $name = trim(implode(' ', array_filter(array_map(fn ($k) => trim((string) ($r[$k] ?? '')), ['make', 'model', 'capacity', 'colour']), 'strlen')));
            if ($name === '') PhoneTrade::no($at.'Type a name for the accessory. Nothing was saved.', 'file');
            $q = trim((string) ($r['quantity'] ?? '')) ?: '1';
            if (!preg_match('/^\d{1,5}(\.0+)?$/D', $q) || (int) $q < 1 || (int) $q > 10000) PhoneTrade::no($at."\"$q\" is not a quantity from 1 to 10000. Nothing was saved.", 'file');
            try { $each = PhoneTrade::pence((string) ($r['purchase'] ?? ''), 'the purchase price'); $sale = PhoneTrade::pence((string) ($r['sale'] ?? ''), 'the sale price'); } catch (ValidationException $e) { PhoneTrade::no($at.$e->getMessage(), 'file'); }
            $items[] = ['product_id' => 0, 'name' => mb_substr($name, 0, 180), 'quantity' => (int) $q, 'each' => (int) $each, 'sale' => (int) $sale] + (isset($r['foreign']) ? ['foreign' => (int) $r['foreign']] : []);
        }
        if (count($items) > 200) PhoneTrade::no('Add up to 200 accessories at a time. This file has '.count($items).'.', 'file');
        return [$phones, $items];
    }

    /**
     * What this shop already knows about an IMEI, a barcode or a SKU: the details to fill in, or the accessory it is.
     * An IMEI nobody has seen is matched on its first 8 digits, which are the same for every phone of one model.
     */
    public static function known(int $shop, string $code): array
    {
        $code = PhoneTrade::clean($code, 120); $serial = strtoupper(preg_replace('/[\s-]+/', '', $code));
        if ($serial === '') return [];
        $cols = ['k.type', 'k.make', 'k.model', 'k.capacity', 'k.grade', 'k.colour', 'k.specs'];
        $tell = fn (?object $k, string $say, array $not = []) => $k ? ['fields' => array_filter(array_diff_key(['type' => $k->type ?: 'Phone', 'make' => $k->make, 'model' => $k->model, 'capacity' => $k->capacity, 'grade' => $k->grade, 'colour' => $k->colour], array_flip($not)), fn ($v) => (string) $v !== ''), 'say' => $say] : null;
        $units = fn () => DB::table('ra_serial_units as u')->join('ra_phone_products as k', 'k.ra_product_id', '=', 'u.ra_product_id')->where('u.ra_shop_id', $shop);
        if ($u = $units()->where('u.serial', $serial)->first([...$cols, 'u.status'])) return $tell($u, in_array($u->status, PhoneMoves::owned(), true) ? 'This one is already in your stock.' : 'You had this one before. Its details are filled in.');
        $p = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->where(fn ($q) => $q->where('barcode', $code)->orWhere('sku', $code))->orderBy('id')->first(['id', 'name', 'serialized']);
        if ($p && !$p->serialized) return ['item' => $p->name.' · #'.$p->id, 'say' => $p->name.' is on the accessories list below.'];
        if ($p) return ['code' => true] + ($tell(DB::table('ra_phone_products as k')->where('k.ra_product_id', $p->id)->first($cols), "Details filled in from $p->name.") ?? ['say' => $p->name.' has no phone details to fill in.']);
        if (!preg_match('/^\d{15}$/D', $serial)) return [];
        $k = $units()->where('u.serial', 'like', substr($serial, 0, 8).'%')->groupBy('k.make', 'k.model')->orderByRaw('COUNT(*) DESC')->first(['k.make', 'k.model', DB::raw('MAX(k.type) as type')]);
        return $k ? $tell((object) ['type' => $k->type, 'make' => $k->make, 'model' => $k->model, 'capacity' => '', 'grade' => '', 'colour' => ''], "Phones with this start were $k->make $k->model. Check it, and add the rest.") : [];
    }

    /** Every make and model this shop knows, as one folded word each. */
    private static function models(int $shop): array
    {
        $all = DB::table('ra_phone_products')->where('ra_shop_id', $shop)->distinct()->get(['make', 'model'])->concat(DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->distinct()->get(['brand as make', 'model']))
            ->concat(PhoneNames::on() ? DB::table('ra_phone_names')->where('ra_shop_id', $shop)->where('of', 'model')->where('off', false)->get(['make', 'name as model']) : []);
        return $all->mapWithKeys(fn ($m) => [Devices::fold($m->make).'|'.Devices::fold(stripos($m->model, $m->make.' ') === 0 ? substr($m->model, strlen($m->make) + 1) : $m->model) => 1])->all();
    }

    /** The same details for every pasted IMEI. @return list<array<string, string>> */
    public static function fromPaste(string $imeis, array $same): array
    {
        $same = array_map(fn ($v) => PhoneTrade::clean((string) $v, 300), array_intersect_key($same, self::FIELDS));
        $out = [];
        foreach (preg_split('/[\r\n,;\t]+/', $imeis) as $i) if (trim($i) !== '') $out[] = ['imei' => PhoneTrade::clean($i, 120)] + $same;
        return $out;
    }

    private static function capacity(string $s): string
    {
        $s = strtoupper(str_replace(' ', '', $s));
        return preg_match('/^\d+$/', $s) ? ((int) $s >= 1024 && (int) $s % 1024 === 0 ? ((int) $s / 1024).'TB' : $s.'GB') : $s;
    }

    private static function tax(string $s): ?string
    {
        $s = mb_strtolower($s);
        return $s === '' ? null : (str_contains($s, 'margin') ? 'margin' : (str_contains($s, 'reverse') ? 'reverse' : (preg_match('/standard|^20|^vat/', $s) ? 'standard' : '?')));
    }

    /** "Core i5, 8GB memory, 13.3 inch, 2019", for laptops and other computers. */
    private static function specs(array $r): string
    {
        $v = array_map(fn ($k) => PhoneTrade::clean($r[$k], 60), ['cpu' => 'cpu', 'ram' => 'ram', 'screen' => 'screen', 'year' => 'year']);
        if ($v['ram'] !== '') $v['ram'] = (preg_match('/^\d+$/', $v['ram']) ? $v['ram'].'GB' : $v['ram']).' memory';
        if (preg_match('/^\d+(\.\d+)?$/', $v['screen'])) $v['screen'] .= ' inch';
        return mb_substr(implode(', ', array_filter($v, 'strlen')), 0, 150);
    }

    private static function kind(string $type): string
    {
        return preg_match('/laptop|computer|tablet|ipad|watch|console|macbook|desktop/i', $type) ? 'other' : 'phone';
    }

    /**
     * Checks every row and saves nothing.
     * @return array{rows: list<array>, ready: int, problems: int, cost: int}
     */
    public static function check(int $shop, array $rows, bool $known = false): array
    {
        if (!$rows) PhoneTrade::no('Add at least one IMEI.');
        if (count($rows) > ($max = (int) config('ra_phone_trade.max_in'))) PhoneTrade::no("Add up to $max phones at a time. This list has ".count($rows).'.');
        $serials = [];
        foreach ($rows as $r) $serials[] = strtoupper(preg_replace('/[\s-]+/', '', (string) ($r['imei'] ?? '')));
        $have = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', array_values(array_unique(array_merge($serials, array_column($rows, 'imei')))))->get(['serial', 'status', 'ra_sale_id'])->keyBy(fn ($u) => strtoupper($u->serial));
        $vat = PhoneTrade::vat($shop);
        $models = $known ? self::models($shop) : [];
        $seen = []; $out = []; $bad = $cost = 0;
        foreach ($rows as $n => $r) {
            $r += array_fill_keys(array_keys(self::FIELDS), '');
            $x = ['line' => $n + 1, 'type' => PhoneTrade::clean($r['type'], 40), 'make' => PhoneTrade::clean($r['make'], 80), 'model' => PhoneTrade::clean($r['model'], 120), 'capacity' => self::capacity(PhoneTrade::clean($r['capacity'], 30)),
                'grade' => PhoneTrade::clean($r['grade'], 80), 'colour' => PhoneTrade::clean($r['colour'], 80), 'imei' => PhoneTrade::clean($r['imei'], 120), 'info' => PhoneTrade::clean($r['info'], 300), 'purchase' => null, 'sale' => null, 'tax' => self::tax($r['tax']), 'again' => false, 'specs' => self::specs($r), 'foreign' => $r['foreign'] ?? null];
            $why = [];
            // A model typed as "Apple iPhone 14" with Make Apple is the same phone as "iPhone 14".
            if ($x['make'] !== '' && stripos($x['model'], $x['make'].' ') === 0) $x['model'] = trim(substr($x['model'], strlen($x['make'])));
            if ($x['make'] === '') $why[] = 'Type the make.';
            if ($x['model'] === '') $why[] = 'Type the model.';
            if ($known && $x['make'] !== '' && $x['model'] !== '' && !isset($models[Devices::fold($x['make']).'|'.Devices::fold($x['model'])])) $why[] = 'This is a new model, and you chose existing models only.';
            try { $x['imei'] = RaPriceStock::imei($x['imei'], self::kind($x['type'])); } catch (ValidationException $e) { $why[] = $x['imei'] === '' ? 'Type the IMEI.' : $e->getMessage(); }
            foreach (['purchase' => 'the purchase price', 'sale' => 'the sale price'] as $f => $what) try { $x[$f] = PhoneTrade::pence($r[$f], $what); } catch (ValidationException $e) { $why[] = $e->getMessage(); }
            if ($x['tax'] === '?') { $x['tax'] = null; $why[] = 'Tax must be Margin, Standard or Reverse.'; }
            if ($x['tax'] === 'reverse') $x['tax'] = 'standard'; // it was bought with VAT dealt with on that invoice; how it is sold is chosen on the sale
            if (!$vat) $x['tax'] = null;
            if ($x['tax'] === 'margin' && !$x['purchase']) $why[] = 'A margin phone needs its purchase price.';
            $k = strtoupper($x['imei']);
            if ($k !== '' && isset($seen[$k])) $why[] = 'This IMEI is on the list twice.';
            $seen[$k] = true;
            if ($u = $have->get($k)) {
                if (in_array($u->status, ['sold', 'returned_to_supplier', 'removed'], true)) $x['again'] = true;
                else $why[] = in_array($u->status, PhoneMoves::owned(), true) ? 'This IMEI is already in your stock.' : 'This IMEI is already on record ('.str_replace('_', ' ', $u->status).').';
            }
            $x['why'] = implode(' ', array_unique($why));
            $bad += $why ? 1 : 0; $cost += (int) $x['purchase'];
            $out[] = $x;
        }
        return ['rows' => $out, 'ready' => count($out) - $bad, 'problems' => $bad, 'cost' => $cost];
    }

    // ---------------------------------------------------------------- saving

    public static function supplier(int $shop, ?int $id, ?string $new): ?int
    {
        if ($id) return DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $id)->exists() ? $id : PhoneTrade::no('Choose a supplier from your list.', 'supplier_id');
        $new = PhoneTrade::clean($new, 180);
        if ($new === '') return null;
        $same = DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->get(['id', 'name'])->first(fn ($s) => Devices::fold($s->name) === Devices::fold($new));
        return (int) ($same->id ?? DB::table('ra_po_suppliers')->insertGetId(['ra_shop_id' => $shop, 'name' => $new, 'created_at' => now(), 'updated_at' => now()]));
    }

    public static function key(array $x): string
    {
        return hash('sha256', implode('|', array_map(fn ($f) => Devices::fold($x[$f] ?? ''), ['make', 'model', 'capacity', 'grade', 'colour'])).(($x['specs'] ?? '') !== '' ? '|'.Devices::fold($x['specs']) : ''));
    }

    public static function name(array|object $x): string
    {
        $x = (array) $x;
        return mb_substr(implode(' ', array_filter([$x['make'] ?? '', $x['model'] ?? '', $x['capacity'] ?? '', $x['specs'] ?? '', $x['colour'] ?? '', $x['grade'] ?? ''], fn ($v) => (string) $v !== '')), 0, 180);
    }

    /** The product for these words: ours, the one on the Prices page, or a new one that is not on the website. */
    public static function product(int $shop, array $x): int
    {
        $key = self::key($x);
        if ($id = DB::table('ra_phone_products as k')->join('ra_products as p', 'p.id', '=', 'k.ra_product_id')->where('k.ra_shop_id', $shop)->where('k.name_key', $key)->where('p.serialized', 1)->first(['p.id', 'p.is_active'])) {
            if (!$id->is_active) PhoneTrade::no(self::name($x).' is switched off in your products. Switch it on first.');
            return (int) $id->id;
        }
        preg_match('/^(\d+)(GB|TB)$/', $x['capacity'], $m);
        $gb = $m ? (int) $m[1] * ($m[2] === 'TB' ? 1024 : 1) : 0;
        $names = array_unique([Devices::fold($x['model']), Devices::fold($x['make'].' '.$x['model'])]);
        $device = DB::table('ra_catalog_devices')->where('ra_shop_id', $shop)->whereIn(DB::raw('LOWER(model)'), $names)->whereRaw('LOWER(brand) = ?', [Devices::fold($x['make'])])->orderBy('id')->first(['id']);
        $found = $device && ($x['specs'] ?? '') === '' ? DB::table('ra_products as p')->join('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->where('p.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 1)->where('d.channel', 'buy')->where('d.device_id', $device->id)
            ->whereNotIn('p.id', DB::table('ra_phone_products')->where('ra_shop_id', $shop)->select('ra_product_id'))->orderBy('p.id')->get(['p.id', 'd.storage_gb', 'd.condition', 'd.colour'])
            ->first(fn ($p) => (int) $p->storage_gb === $gb && Devices::fold($p->condition) === Devices::fold($x['grade']) && Devices::fold($p->colour) === Devices::fold($x['colour'])) : null;
        $id = (int) ($found->id ?? 0);
        if (!$id) {
            $part = fn ($s) => preg_replace('/[^A-Za-z0-9]+/', '', (string) $s);
            $base = mb_substr(strtoupper(implode('-', array_filter(['PH', $part($x['make']), $part($x['model']), $x['capacity'], $part($x['grade']), $part($x['colour'])]))), 0, 90);
            for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
            $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => self::name($x), 'sku' => $sku, 'category' => 'Devices', 'barcode' => null, 'price_pence' => (int) $x['sale'], 'cost_pence' => 0,
                'vat_bps' => PhoneTrade::vat($shop) ? 2000 : 0, 'serialized' => 1, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'buy', 'category_id' => null, 'device_id' => $device->id ?? null, 'brand' => $x['make'],
                'condition' => $x['grade'] ?: null, 'colour' => $x['colour'] ?: null, 'storage_gb' => $gb ?: null, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('ra_phone_products')->insert(['ra_product_id' => $id, 'ra_shop_id' => $shop, 'name_key' => $key, 'type' => $x['type'] ?: null, 'make' => $x['make'], 'model' => $x['model'], 'capacity' => $x['capacity'] ?: null, 'specs' => ($x['specs'] ?? '') ?: null,
            'grade' => $x['grade'] ?: null, 'colour' => $x['colour'] ?: null, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    /**
     * Saves a checked list, all or none. Sending the same request twice returns the first batch.
     * $d: supplier_id, new_supplier, reference, received_on, note, supplier_type, expected, place, delivery_id (to add to one already saved), other (accessories in the delivery, written down only), items (accessories that go into stock: product_id or name, quantity, each, sale), trade_in, request_key
     */
    public static function save(int $shop, int $branch, int $user, array $rows, array $d): object
    {
        $hash = hash('sha256', json_encode([$branch, $rows, array_diff_key($d, ['request_key' => 1])]));
        return DB::transaction(function () use ($shop, $branch, $user, $rows, $d, $hash) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if ($was = DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->first()) {
                if (!hash_equals($was->request_hash, $hash)) abort(409, 'This form was already used for a different list. Start again.');
                return $was;
            }
            if ($was = DB::table('ra_phone_batch_adds')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->first()) {
                if (!hash_equals($was->request_hash, $hash)) abort(409, 'This form was already used for a different list. Start again.');
                return DB::table('ra_phone_batches')->where('id', $was->ra_phone_batch_id)->first();
            }
            $into = null;
            if (!empty($d['delivery_id'])) {
                $into = DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('id', $d['delivery_id'])->lockForUpdate()->first() ?? PhoneTrade::no('That delivery was not found at this branch.');
                if ($into->finished) PhoneTrade::no("Delivery $into->id is finished. Open it again first, then add the late phones.");
                $d = ['supplier_id' => $into->ra_po_supplier_id, 'new_supplier' => null, 'reference' => $into->reference, 'received_on' => $into->received_on] + $d;
            }
            $items = $d['items'] ?? [];
            $check = $rows || !$items ? self::check($shop, $rows, !empty($d['known_only'])) : ['rows' => [], 'ready' => 0, 'problems' => 0, 'cost' => 0];
            if ($check['problems']) PhoneTrade::no('Fix or remove the '.$check['problems'].' row(s) marked in red. Nothing was added.');
            $supplier = self::supplier($shop, (int) ($d['supplier_id'] ?? 0) ?: null, $d['new_supplier'] ?? null);
            $ref = PhoneTrade::clean($d['reference'] ?? '', 100);
            $margin = in_array('margin', array_column($check['rows'], 'tax'), true);
            if ($margin && (!$supplier || $ref === '' || !isset(self::SUPPLIER_TYPES[$d['supplier_type'] ?? '']))) PhoneTrade::no('Margin phones need the supplier, their invoice number and who sold them to you.', 'reference');
            $n = count($check['rows']);
            $expected = (int) ($d['expected'] ?? 0) ?: null;
            if ($into) {
                $batch = (int) $into->id;
                DB::table('ra_phone_batch_adds')->insert(['ra_shop_id' => $shop, 'ra_phone_batch_id' => $batch, 'unit_count' => $n, 'cost_pence' => $check['cost'], 'request_key' => $d['request_key'], 'request_hash' => $hash, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_phone_batches')->where('id', $batch)->update(['unit_count' => $into->unit_count + $n, 'cost_pence' => $into->cost_pence + $check['cost'], 'finished' => $into->expected_count && $into->unit_count + $n >= $into->expected_count, 'updated_at' => now()]);
            } else $batch = DB::table('ra_phone_batches')->insertGetId(['expected_count' => $expected, 'finished' => !$expected || $n >= $expected, 'ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_po_supplier_id' => $supplier, 'reference' => $ref ?: null, 'received_on' => $d['received_on'], 'note' => PhoneTrade::clean($d['note'] ?? '', 500) ?: null,
                'unit_count' => count($check['rows']), 'cost_pence' => $check['cost'], 'request_key' => $d['request_key'], 'request_hash' => $hash, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
            self::money($batch, $into, array_merge($rows, array_map(fn ($i) => ['foreign' => (int) ($i['foreign'] ?? 0) * $i['quantity']], $items)), $d['currency'] ?? null, $d['rate'] ?? null);
            if (Accounts::more() && ($more = array_filter(['other_count' => (int) ($d['other'] ?? 0) + (int) ($into->other_count ?? 0), 'trade_in' => !empty($d['trade_in'])]))) DB::table('ra_phone_batches')->where('id', $batch)->update($more);
            if ($items) self::items($shop, $branch, $user, $batch, $items);
            if (in_array(true, array_column($check['rows'], 'again'), true)) RaSaleCosts::stamp($shop); // the earlier sale keeps the earlier cost
            $product = [];
            foreach ($check['rows'] as $x) {
                $id = $product[self::key($x)] ??= self::product($shop, $x);
                $unit = $x['again'] ? self::back($shop, $branch, $user, $id, $x['imei']) : null;
                if (!$unit) {
                    RaStockCount::adjust($shop, $branch, $user, ['product_id' => $id, 'change' => 1, 'serial' => $x['imei'], 'reason' => 'purchase']);
                    $unit = (int) DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $x['imei'])->value('id');
                }
                DB::table('ra_unit_details')->updateOrInsert(['ra_serial_unit_id' => $unit], ['ra_shop_id' => $shop, 'ra_phone_batch_id' => $batch, 'ra_po_supplier_id' => $supplier, 'received_on' => $d['received_on'],
                    'purchase_pence' => $x['purchase'], 'sale_pence' => $x['sale'], 'tax' => $x['tax'], 'extra_info' => $x['info'] ?: null, 'placed_at' => now(), 'technician_id' => null, 'hold_note' => null, 'created_at' => now(), 'updated_at' => now()] + (PhoneNames::on() ? ['spot' => null] : []));
                PhoneTrade::event($shop, $unit, $user, 'stock-in', null, PhoneTrade::money($x['purchase']) ?: null, "Delivery $batch".($ref ? ", invoice $ref" : ''));
                // The owner still confirms margin on the VAT page or on the delivery; nothing here decides tax.
                if ($x['tax'] === 'margin') DB::table('ra_margin_evidence')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $id, 'serial' => $x['imei'], 'supplier_type' => $d['supplier_type'], 'purchase_reference' => $ref,
                    'purchase_date' => $d['received_on'], 'purchase_pence' => $x['purchase'], 'eligibility_status' => 'pending_review', 'notes' => "Delivery $batch", 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
                if (($d['place'] ?? 'in_stock') !== 'in_stock' && isset(PhoneMoves::PLACES[$d['place']])) PhoneMoves::put(DB::table('ra_serial_units')->where('id', $unit)->first(), $d['place'], $user, null, "Delivery $batch");
            }
            PhoneTrade::audit($shop, $user, 'phones.stock_in', ['batch' => $batch, 'branch_id' => $branch, 'phones' => count($check['rows']), 'cost_pence' => $check['cost'], 'supplier_id' => $supplier]);
            return DB::table('ra_phone_batches')->where('id', $batch)->first();
        }, 3);
    }

    /** Accessories bought with the phones: into stock, on the delivery, and in what it cost. */
    private static function items(int $shop, int $branch, int $user, int $batch, array $items): void
    {
        $sum = $count = 0;
        foreach ($items as $i) {
            $p = $i['product_id'] ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 0)->where('is_active', 1)->where('id', $i['product_id'])->first(['id', 'name', 'cost_pence'])
                : DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 0)->where('is_active', 1)->whereRaw('LOWER(name) = ?', [mb_strtolower($i['name'])])->orderBy('id')->first(['id', 'name', 'cost_pence']);
            if (!$p && $i['product_id']) PhoneTrade::no('Pick '.$i['name'].' from the list again. Nothing was saved.', 'items');
            if (!$p) {
                $base = mb_substr('AC-'.(strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $i['name']), '-')) ?: 'ITEM'), 0, 90);
                for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
                $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $i['name'], 'sku' => $sku, 'category' => 'Accessories', 'barcode' => null, 'price_pence' => (int) $i['sale'], 'cost_pence' => (int) $i['each'],
                    'vat_bps' => PhoneTrade::vat($shop) ? 2000 : 0, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
                $p = (object) ['id' => $id, 'name' => $i['name']];
            }
            RaStockCount::adjust($shop, $branch, $user, ['product_id' => (int) $p->id, 'change' => (int) $i['quantity'], 'reason' => 'purchase']);
            DB::table('ra_phone_batch_items')->insert(['ra_shop_id' => $shop, 'ra_phone_batch_id' => $batch, 'ra_product_id' => $p->id, 'name' => mb_substr($p->name, 0, 180), 'quantity' => $i['quantity'], 'each_pence' => $i['each'], 'created_at' => now(), 'updated_at' => now()]);
            $sum += $i['quantity'] * $i['each']; $count += $i['quantity'];
        }
        DB::table('ra_phone_batches')->where('id', $batch)->update(['cost_pence' => DB::raw('cost_pence + '.(int) $sum), 'other_count' => DB::raw('COALESCE(other_count, 0) + '.(int) $count)]);
    }

    /**
     * Takes a delivery that was entered by mistake off again: its phones leave stock, and the supplier's balance follows because the delivery is gone.
     * Refused as soon as anything else was done with one of them. Returns how many phones went.
     */
    public static function undo(int $shop, int $batch, int $user): int
    {
        return DB::transaction(function () use ($shop, $batch, $user) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            $b = DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('id', $batch)->lockForUpdate()->first() ?? abort(404);
            $units = DB::table('ra_serial_units as u')->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $shop)->where('i.ra_phone_batch_id', $batch)->orderBy('u.id')->lockForUpdate()->get(['u.*']);
            $no = fn (string $why) => PhoneTrade::no($why.' Nothing was deleted.', 'delivery');
            if (Accounts::more() && $b->trade_in) $no('A trade-in stays on record, because the seller was paid for it.');
            if ($units->count() !== (int) $b->unit_count) $no('Some of its phones came in again on a later delivery.');
            if ($u = $units->first(fn ($u) => !in_array($u->status, PhoneMoves::owned(), true))) $no("$u->serial is no longer in your stock: ".mb_strtolower(PhoneMoves::name($u->status)).'.');
            PhoneMoves::free($shop, $units);
            if ($s = DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->whereIn('serial', $units->pluck('serial'))->whereNull('ra_sale_line_id')->where('notes', 'like', "Delivery $batch%")->whereNotIn('eligibility_status', ['pending_review', 'rejected'])->value('serial')) $no("Margin VAT is confirmed for $s.");
            if (Schema::hasTable('ra_seller_ids') && Schema::hasColumn('ra_seller_ids', 'ra_phone_batch_id') && DB::table('ra_seller_ids')->where('ra_shop_id', $shop)->where('ra_phone_batch_id', $batch)->whereNull('deleted_at')->exists()) $no('The seller\'s ID is kept with it.');
            foreach (Accounts::more() ? DB::table('ra_phone_batch_items')->where('ra_phone_batch_id', $batch)->get() : [] as $i) {
                try { RaStockCount::adjust($shop, (int) $b->ra_branch_id, $user, ['product_id' => (int) $i->ra_product_id, 'change' => -(int) $i->quantity, 'reason' => 'correction']); }
                catch (ValidationException) { $no("There are fewer than $i->quantity of $i->name left in stock."); }
            }
            if (Accounts::more()) DB::table('ra_phone_batch_items')->where('ra_phone_batch_id', $batch)->delete();
            foreach ($units as $u) {
                if ($u->status === 'in_stock') PhoneMoves::count($u, (int) $u->ra_product_id, -1, $user, 'correction');
                DB::table('ra_serial_units')->where('id', $u->id)->update(['status' => 'removed', 'updated_at' => now()]);
                DB::table('ra_unit_details')->where('ra_serial_unit_id', $u->id)->update(['ra_phone_batch_id' => null, 'updated_at' => now()]);
                PhoneTrade::event($shop, (int) $u->id, $user, 'move', PhoneMoves::name($u->status), 'Deleted', "Delivery $batch was deleted");
            }
            DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->whereIn('serial', $units->pluck('serial'))->whereNull('ra_sale_line_id')->where('eligibility_status', 'pending_review')->update(['eligibility_status' => 'rejected', 'updated_at' => now()]);
            DB::table('ra_phone_batch_adds')->where('ra_phone_batch_id', $batch)->delete();
            DB::table('ra_phone_batches')->where('id', $batch)->delete();
            PhoneTrade::audit($shop, $user, 'phones.delivery_deleted', ['delivery' => $batch, 'phones' => $units->count(), 'cost_pence' => (int) $b->cost_pence, 'supplier_id' => $b->ra_po_supplier_id, 'reference' => $b->reference, 'received_on' => $b->received_on]);
            return $units->count();
        }, 3);
    }

    /** The IDs of these rows' phones, for printing their labels. None when there are more than one print can hold. */
    public static function ids(int $shop, array $rows): array
    {
        $s = array_map(fn ($r) => preg_replace('/[\s-]+/', '', (string) ($r['imei'] ?? '')), $rows);
        if (!$s || count($s) > \App\Services\RaLabels::MAX_LABELS) return [];
        return DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', array_values(array_unique(array_merge($s, array_map('strtoupper', $s), array_column($rows, 'imei')))))->orderBy('id')->pluck('id')->all();
    }

    /** What the delivery cost in the supplier's own currency. A delivery with costs in two currencies shows pounds only. */
    private static function money(int $batch, ?object $into, array $rows, ?string $code, ?string $rate): void
    {
        if (!Currency::on() || (!$code && !($into->currency ?? null))) return;
        $n = array_sum(array_map(fn ($r) => (int) ($r['foreign'] ?? 0), $rows));
        if ($into && $into->unit_count && ($into->currency ?? null) !== $code) $code = null;
        DB::table('ra_phone_batches')->where('id', $batch)->update($code ? ['currency' => $code, 'rate_micro' => (int) round((float) $rate * 1000000), 'currency_minor' => $n + (int) ($into->currency_minor ?? 0)] : ['currency' => null, 'rate_micro' => null, 'currency_minor' => null]);
    }

    /** Purchase prices typed in another currency, as pounds. */
    public static function convert(array $rows, ?array $cur): array
    {
        if ($cur) foreach ($rows as &$r) if (($m = Currency::minor((string) ($r['purchase'] ?? ''))) !== null) $r = ['purchase' => Currency::typed((string) $r['purchase'], $cur), 'foreign' => $m] + $r;
        return $rows;
    }

    /** A phone the shop sold before and has bought again: the same IMEI record comes back into stock. */
    private static function back(int $shop, int $branch, int $user, int $product, string $imei): int
    {
        DB::table('ra_products')->where('id', $product)->lockForUpdate()->first(['id']);
        $u = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('serial', $imei)->lockForUpdate()->first();
        if (!$u || !in_array($u->status, ['sold', 'returned_to_supplier', 'removed'], true)) PhoneTrade::no("$imei changed while you were working. Check the list again.");
        DB::table('ra_serial_units')->where('id', $u->id)->update(['ra_branch_id' => $branch, 'ra_product_id' => $product, 'status' => 'in_stock', 'ra_sale_id' => null, 'box_number' => null, 'row_number' => null, 'updated_at' => now()]);
        $at = ['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product];
        DB::table('ra_stocks')->insertOrIgnore($at + ['quantity' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->where($at)->increment('quantity', 1, ['updated_at' => now()]);
        DB::table('ra_stock_movements')->insert($at + ['user_id' => $user, 'quantity_change' => 1, 'reason' => 'purchase', 'serial' => $imei, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_unit_costs')->where('ra_serial_unit_id', $u->id)->update(['past' => true]);
        return (int) $u->id;
    }

    // ---------------------------------------------------------------- one phone's money and notes

    /** Rows of phones with their details, whatever way they came into stock. Money comes from here for every page. */
    public static function query(int $shop, array $branches)
    {
        $extra = DB::table('ra_unit_costs')->whereNull('removed_at')->where('past', false)->where('ra_shop_id', $shop)->groupBy('ra_serial_unit_id')->selectRaw('ra_serial_unit_id as unit, SUM(pence) as extra, COUNT(*) as extras');
        return DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->leftJoin('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->leftJoin('ra_phone_products as k', 'k.ra_product_id', '=', 'p.id')
            ->leftJoin('ra_catalog_product_details as d', 'd.product_id', '=', 'p.id')->leftJoin('ra_po_suppliers as s', 's.id', '=', 'i.ra_po_supplier_id')->leftJoin('ra_branches as b', 'b.id', '=', 'u.ra_branch_id')
            ->leftJoinSub($extra, 'x', 'x.unit', '=', 'u.id')->where('u.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches)
            ->select(['u.id', 'u.serial', 'u.status', 'u.ra_branch_id', 'u.ra_product_id', 'u.ra_sale_id', 'u.box_number', 'u.row_number', 'u.created_at as added', 'p.name', 'p.sku', 'p.price_pence', 'p.cost_pence', 'b.name as branch', 's.name as supplier', 'i.ra_phone_batch_id as batch',
                'i.received_on', 'i.purchase_pence', 'i.sale_pence', 'i.tax', 'i.extra_info', 'i.placed_at', 'i.technician_id', 'i.hold_note', 'x.extra', 'x.extras', 'k.type', 'k.make as kmake', 'k.model as kmodel', 'k.capacity as kcapacity', 'k.specs', 'k.grade as kgrade', 'k.colour as kcolour', 'd.brand', 'd.condition', 'd.colour as dcolour', 'd.storage_gb'])->when(PhoneNames::on(), fn ($q) => $q->addSelect('i.spot'));
    }

    /** Fills in cost for phones that came from a purchase order or a customer, and one set of names for the columns. */
    public static function dress(int $shop, Collection $rows): Collection
    {
        $need = $rows->whereNull('purchase_pence')->pluck('id')->all();
        $cost = $need ? RaSaleCosts::bought($need) : [];
        return $rows->map(function ($u) use ($cost) {
            $u->purchase = $u->purchase_pence !== null ? (int) $u->purchase_pence : ($cost[(int) $u->id] ?? null);
            $u->extra = (int) $u->extra;
            $u->cost = $u->purchase === null ? null : $u->purchase + $u->extra;
            $u->price = (int) ($u->sale_pence ?? $u->price_pence);
            $u->make = $u->kmake ?? (string) $u->brand;
            $u->model = $u->kmodel ?? $u->name;
            $u->capacity = $u->kcapacity ?? ($u->kmodel === null && $u->storage_gb ? str_replace(' ', '', Devices::size((int) $u->storage_gb)) : '');
            $u->grade = $u->kgrade ?? (string) $u->condition;
            $u->colour = $u->kcolour ?? (string) $u->dcolour;
            $u->group = $u->kmodel === null ? $u->name : self::name(['make' => $u->make, 'model' => $u->model, 'capacity' => $u->capacity, 'specs' => (string) $u->specs, 'grade' => $u->grade]);
            if ($u->specs) $u->model .= ' ('.$u->specs.')';
            $u->since = substr((string) ($u->received_on ?? $u->added), 0, 10);
            $u->here = substr((string) ($u->placed_at ?? $u->since), 0, 10); // when it came to this place
            $u->place = in_array($u->status, PhoneMoves::SPOTS, true) && ($u->spot ?? null) ? $u->spot : PhoneMoves::name($u->status);
            return $u;
        });
    }

    /** @return list<string> */
    public static function serials(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', strtoupper($text)) as $s) if (($s = str_replace('-', '', $s)) !== '') $out[$s] = $s;
        return array_values(array_map('strval', $out));
    }

    /** In-stock phones for these IMEIs at the branches this person works at; anything else stops the whole list. */
    public static function units(int $shop, array $branches, array $serials, bool $any = false): Collection
    {
        if (!$serials) PhoneTrade::no('Scan or type at least one IMEI.', 'imeis');
        if (count($serials) > ($max = (int) config('ra_phone_trade.max_costs'))) PhoneTrade::no("Do up to $max phones at a time. This list has ".count($serials).'.', 'imeis');
        $rows = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('serial', $serials)->orderBy('id')->lockForUpdate()->get()->keyBy('serial');
        $bad = array_values(array_filter($serials, fn ($s) => !isset($rows[$s]) || (!$any && !in_array($rows[$s]->status, PhoneMoves::owned(), true))));
        if ($bad) PhoneTrade::no('Not in your stock: '.implode(', ', array_slice($bad, 0, 10)).(count($bad) > 10 ? ' and '.(count($bad) - 10).' more' : '').'. Nothing was changed.', 'imeis');
        return $rows->values();
    }

    /** Adds a cost, extra info or both to many phones at once. */
    public static function add(int $shop, array $branches, int $user, array $serials, ?int $pence, string $what, ?string $info): int
    {
        if (!$pence && $info === null) PhoneTrade::no('Type a cost, some extra info, or both.', 'cost');
        if ($pence && $what === '') PhoneTrade::no('Say what the cost was for, such as Screen.', 'what');
        return DB::transaction(function () use ($shop, $branches, $user, $serials, $pence, $what, $info) {
            $units = self::units($shop, $branches, $serials);
            foreach ($units as $u) {
                self::detail($shop, (int) $u->id);
                if ($pence) self::cost($shop, (int) $u->id, $user, $pence, $what);
                if ($info !== null) self::set($shop, (int) $u->id, $user, 'info', $info ?: null);
            }
            PhoneTrade::audit($shop, $user, 'phones.extra_cost', ['phones' => $units->count(), 'pence' => $pence, 'what' => $what, 'info' => $info !== null]);
            return $units->count();
        }, 3);
    }

    public static function cost(int $shop, int $unit, int $user, int $pence, string $what): void
    {
        self::detail($shop, $unit);
        DB::table('ra_unit_costs')->insert(['ra_shop_id' => $shop, 'ra_serial_unit_id' => $unit, 'what' => $what, 'pence' => $pence, 'created_by' => $user, 'created_at' => now(), 'updated_at' => now()]);
        PhoneTrade::event($shop, $unit, $user, 'cost', null, PhoneTrade::money($pence), $what);
    }

    public static function removeCost(int $shop, array $branches, int $user, int $id): void
    {
        DB::transaction(function () use ($shop, $branches, $user, $id) {
            $c = DB::table('ra_unit_costs as c')->join('ra_serial_units as u', 'u.id', '=', 'c.ra_serial_unit_id')->where('c.ra_shop_id', $shop)->whereIn('u.ra_branch_id', $branches)->where('c.id', $id)->whereNull('c.removed_at')->lockForUpdate()->first(['c.*', 'u.status']);
            abort_unless($c, 404);
            if (!in_array($c->status, PhoneMoves::owned(), true) || $c->past) PhoneTrade::no('This phone was sold, so its cost stays as it was.', 'cost');
            DB::table('ra_unit_costs')->where('id', $id)->update(['removed_at' => now(), 'removed_by' => $user, 'updated_at' => now()]);
            PhoneTrade::event($shop, (int) $c->ra_serial_unit_id, $user, 'cost-off', PhoneTrade::money((int) $c->pence), null, $c->what);
        }, 3);
    }

    public static function detail(int $shop, int $unit): object
    {
        DB::table('ra_unit_details')->insertOrIgnore(['ra_serial_unit_id' => $unit, 'ra_shop_id' => $shop, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_unit_details')->where('ra_serial_unit_id', $unit)->where('ra_shop_id', $shop)->lockForUpdate()->first();
    }

    public static function set(int $shop, int $unit, int $user, string $what, int|string|null $to): void
    {
        [$col, $money] = ['info' => ['extra_info', false], 'sale' => ['sale_pence', true], 'purchase' => ['purchase_pence', true]][$what];
        $was = self::detail($shop, $unit)->$col;
        if ((string) $was === (string) $to) return;
        DB::table('ra_unit_details')->where('ra_serial_unit_id', $unit)->update([$col => $to, 'updated_at' => now()]);
        // The delivery it came in on, and so what the supplier is owed, follows the new price.
        if ($what === 'purchase' && ($batch = DB::table('ra_unit_details')->where('ra_serial_unit_id', $unit)->value('ra_phone_batch_id'))) DB::table('ra_phone_batches')->where('ra_shop_id', $shop)->where('id', $batch)->increment('cost_pence', (int) $to - (int) $was);
        PhoneTrade::event($shop, $unit, $user, $what, $money ? (PhoneTrade::money($was === null ? null : (int) $was) ?: null) : $was, $money ? (PhoneTrade::money($to) ?: null) : $to);
    }

    /** One box on the stock list: sale price, purchase price or extra info. */
    public static function edit(int $shop, array $branches, int $user, int $id, string $what, string $value): void
    {
        DB::transaction(function () use ($shop, $branches, $user, $id, $what, $value) {
            $u = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $id)->lockForUpdate()->first();
            abort_unless($u, 404);
            if (!in_array($u->status, PhoneMoves::owned(), true)) PhoneTrade::no('This phone is not in stock any more. Refresh the page.', 'value');
            if ($what === 'purchase' && DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->where('serial', $u->serial)->whereNull('ra_sale_line_id')->where('eligibility_status', '!=', 'rejected')->exists())
                PhoneTrade::no('This phone has a margin VAT record with its purchase price. Change that record first.', 'value');
            self::set($shop, $id, $user, $what, $what === 'info' ? (PhoneTrade::clean($value, 300) ?: null) : PhoneTrade::pence($value, 'the price', 'value'));
            if ($what === 'sale') GridPhones::lead($shop, $user, [(int) $u->ra_product_id]);
        }, 3);
    }

    // ---------------------------------------------------------------- one IMEI, everything about it

    public static function history(int $shop, array $branches, string $q): ?array
    {
        $serial = self::serials($q)[0] ?? '';
        $u = $serial === '' ? null : self::dress($shop, self::query($shop, $branches)->whereIn('u.serial', array_unique([$serial, trim($q)]))->limit(1)->get())->first();
        if (!$u) return null;
        $line = [];
        $who = fn ($id) => (int) $id;
        foreach (DB::table('ra_stock_movements as m')->leftJoin('ra_branches as b', 'b.id', '=', 'm.ra_branch_id')->where('m.ra_shop_id', $shop)->whereIn('m.ra_branch_id', $branches)->where('m.serial', $u->serial)->orderBy('m.id')->get(['m.*', 'b.name as branch']) as $m)
            $line[] = [$m->created_at, $m->quantity_change > 0 ? 'In' : 'Out', ucfirst(str_replace('_', ' ', $m->reason)), $m->branch, $m->ra_sale_id, $who($m->user_id)];
        $words = ['stock-in' => 'Stock in', 'cost' => 'Extra cost added', 'cost-off' => 'Extra cost taken off', 'info' => 'Extra info changed', 'sale' => 'Sale price changed', 'purchase' => 'Purchase price changed', 'move' => 'Moved', 'grade' => 'Grade or colour changed'];
        foreach (DB::table('ra_unit_events')->where('ra_shop_id', $shop)->where('ra_serial_unit_id', $u->id)->orderBy('id')->get() as $e)
            $line[] = [$e->created_at, $words[$e->kind] ?? ucfirst(str_replace('-', ' ', $e->kind)), trim(($e->was !== null && $e->now !== null ? "$e->was to $e->now" : ($e->now ?? $e->was ?? '')).($e->note ? ($e->was !== null || $e->now !== null ? ', ' : '').$e->note : '')), null, null, $who($e->user_id)];
        usort($line, fn ($a, $b) => strcmp((string) $b[0], (string) $a[0]));
        $names = DB::table('users')->where('ra_shop_id', $shop)->whereIn('id', array_filter(array_unique(array_column($line, 5))))->pluck('name', 'id');
        return ['u' => $u, 'line' => array_map(fn ($l) => array_replace($l, [5 => $names[$l[5]] ?? '']), $line),
            'costs' => DB::table('ra_unit_costs')->where('ra_shop_id', $shop)->where('ra_serial_unit_id', $u->id)->whereNull('removed_at')->orderByDesc('id')->get(),
            'sales' => DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')->leftJoin('ra_sale_extras as e', 'e.ra_sale_id', '=', 's.id')
                ->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('l.ra_serial_unit_id', $u->id)->orderByDesc('s.id')->get(['s.id', 's.created_at', 's.status', 'l.line_pence', 'c.name as customer', 'e.sale_type'])];
    }
}
