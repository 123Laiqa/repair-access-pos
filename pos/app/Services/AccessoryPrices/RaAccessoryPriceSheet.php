<?php

namespace App\Services\AccessoryPrices;

use App\Services\{RaSupplierCatalogue, RaTradeBuying};
use App\Services\RepairPrices\{RaPartSellers, RaRepairPriceSheet as Models};
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

/**
 * The accessory price sheet. A row is one of the shop's own accessories, or a usual accessory it has no price for yet. The price is
 * the product's own price, so the till, stock and website use the same one. A usual accessory becomes a product when it is first priced.
 */
final class RaAccessoryPriceSheet
{
    public static function on(int $shop): bool
    {
        $s = trim((string) config('ra_accessory_prices.shops'));
        return $shop > 0 && ($s === 'all' || in_array((string) $shop, array_map('trim', explode(',', $s)), true));
    }

    private static function plain(string $s): string
    {
        return ' '.trim(preg_replace('/[^a-z0-9.+]+/', ' ', mb_strtolower($s))).' ';
    }

    /**
     * What an accessory is, from its name: [tab, accessory, type], with type null when the name does not say. Null when it is none of the usual ones.
     * @param array<int, string> $models model id => plain name
     */
    public static function kind(string $name, array $models = []): ?array
    {
        $n = self::plain($name);
        $has = fn (string $words) => (bool) preg_match('/ (?:'.$words.') /', $n);
        $model = function () use ($name, $models) {
            $hit = RaPartSellers::fits($name, $models);
            $names = array_values(array_unique(array_intersect_key($models, array_flip($hit))));
            if (count($names) === 1) return $names[0];
            // Names a phone range the shop has no model for: not "any model", and not known either.
            return $names || preg_match('/ (iphone|ipad|galaxy|pixel|huawei|oneplus|xiaomi|redmi|honor|oppo|nokia|motorola|sony|watch) /', self::plain($name)) ? null : 'Any model';
        };
        $watt = preg_match('/ (\d{1,3})(?:\.0)? ?w(?:att)? /', $n, $m) ? $m[1].'W' : null;
        $ends = [];
        if ($has('usb c|type c|usb type c|usbc')) $ends[] = 'USB-C';
        if ($has('lightning|8 pin')) $ends[] = 'Lightning';
        if ($has('usb a|usb')) { if (preg_match('/ usb (?!c |type c )/', $n)) array_unshift($ends, 'USB-A'); }
        // Spares and holders are not on the usual list.
        if ($has('port|flex|dock connector|holder|mount|repair|tool|adhesive')) return null;
        if ($has('screen protectors?|tempered glass|privacy glass|glass protectors?|camera glass|lens protectors?|camera protectors?|protector')) {
            $k = $has('camera|lens') ? 'Camera glass' : ($has('privacy') ? 'Privacy glass' : 'Tempered glass');
            return ['Screen protectors', $k, $model()];
        }
        if ($has('power ?banks?|powerbanks?')) return ['Chargers', 'Power bank', preg_match('/ (\d{1,3}) ?000 ?mah /', $n, $m) ? $m[1].',000 mAh' : null];
        if ($has('earbuds?|airpods?|buds|tws')) return $has('case|cover') ? null : ['Earphones', 'Wireless earbuds', 'Any model'];
        if ($has('headphones?|headset')) return ['Earphones', 'Headphones', $has('wireless|bluetooth') ? 'Wireless' : ($has('wired|3.5mm|3.5 mm') ? 'Wired' : null)];
        if ($has('earphones?')) return $has('wireless|bluetooth') ? ['Earphones', 'Wireless earbuds', 'Any model'] : ['Earphones', 'Wired earphones', $has('3.5mm|3.5 mm|aux') ? '3.5mm' : (count($ends) === 1 ? $ends[0] : null)];
        if ($has('speakers?')) return $has('bluetooth|wireless|portable') ? ['Speakers', 'Bluetooth speaker', $watt] : null;
        if ($has('chargers?|charging (?:pad|stand|station)|power adapt[eo]r|plug')) {
            if ($has('wireless|magsafe|magnetic|qi')) {
                if (preg_match('/ ([234]) in 1 /', $n, $m)) return ['Chargers', 'Wireless charger', $m[1].' in 1'];
                return ['Chargers', 'Wireless charger', $watt && $has('stand') ? "$watt stand" : ($watt && $has('pad') ? "$watt pad" : null)];
            }
            $end = array_values(array_diff($ends, ['Lightning']));
            return ['Chargers', $has('car|in car') ? 'Car charger' : 'Plug charger', $watt && count($end) === 1 && !$has('cable') ? "$watt {$end[0]}" : null];
        }
        if ($has('cables?|leads?')) {
            $long = preg_match('/ (\d(?:\.\d)?) ?m(?:etres?|eters?)? /', $n, $m) ? $m[1].'m' : null;
            if (preg_match('/ (?:usb c|type c|usb type c) (?:to|2) (?:usb c|type c|usb type c) /', $n)) $ends = ['USB-C', 'USB-C'];
            if (count($ends) !== 2) return ['Cables', 'Cable', null];
            [$a, $b] = $ends[1] === 'USB-A' ? array_reverse($ends) : $ends;
            return ['Cables', "$a to $b cable", $long];
        }
        if ($has('cases?|covers?')) {
            foreach (['Wallet case' => 'wallet|flip|book|folio', 'Clear case' => 'clear|transparent', 'Silicone case' => 'silicone|gel|tpu', 'Tough case' => 'tough|rugged|armou?r|heavy duty|shockproof'] as $k => $w)
                if ($has($w)) return ['Cases', $k, $model()];
            return ['Cases', 'Case', $model()];
        }
        return null;
    }

    public static function key(string $accessory, string $type): string
    {
        return 'n'.substr(hash('sha256', mb_strtolower("$accessory|$type")), 0, 12);
    }

    /** @return array<int, string> */
    private static function models(int $shop): array
    {
        return Models::models($shop)->mapWithKeys(fn ($m) => [$m->id => trim(self::plain(Models::modelKey($m->brand, $m->model)))])->filter()->all();
    }

    private static function products(int $shop)
    {
        return DB::table('ra_products as p')->join('ra_catalog_product_details as d', fn ($j) => $j->on('d.product_id', '=', 'p.id')->on('d.ra_shop_id', '=', 'p.ra_shop_id'))
            ->where('p.ra_shop_id', $shop)->where('d.channel', 'accessories')->where('p.is_active', 1)->where('p.serialized', 0)
            ->when(Schema::hasTable('ra_accessory_junk'), fn ($q) => $q->whereNotIn('p.id', DB::table('ra_accessory_junk')->where('ra_shop_id', $shop)->select('product_id')));
    }

    /**
     * Every row: [['ref', 'tab', 'accessory', 'type', 'price', 'product', 'match'], ...]. ref is p{product id}, or the usual row's own key.
     * match is what sellers' items are compared by, or null when this one can't be compared.
     */
    public static function rows(int $shop): array
    {
        $models = self::models($shop);
        $title = Models::models($shop)->mapWithKeys(fn ($m) => [$models[$m->id] ?? '' => $m->model])->all();
        $groups = []; $order = []; $have = [];
        foreach (config('ra_accessory_prices.rows') as $tab => $kinds) { $order[$tab] = count($order); $groups[$tab] = array_fill_keys(array_keys($kinds), []); }
        foreach (self::products($shop)->orderBy('p.name')->orderBy('p.id')->get(['p.id', 'p.name', 'p.price_pence', 'p.category', 'd.accessory_type', 'd.connector', 'd.wattage', 'd.compatibility']) as $p) {
            // The name first; the details fill in what it leaves out.
            $k = self::kind($p->name, $models);
            if (!$k || $k[2] === null) $k = self::kind(implode(' ', array_filter([$p->name, $p->accessory_type, $p->wattage, $p->connector, $p->compatibility])), $models) ?? $k;
            [$tab, $accessory, $type] = $k ?? ['More', trim((string) $p->accessory_type) ?: (trim((string) $p->category) ?: 'Accessory'), null];
            $match = $type === null ? null : self::key($accessory, $type);
            if ($match) $have[$match] = ($have[$match] ?? 0) + 1;
            $groups[$tab][$accessory][] = ['ref' => 'p'.$p->id, 'tab' => $tab, 'accessory' => $accessory, 'type' => $type === null ? null : ($title[$type] ?? $type), 'name' => $p->name,
                'price' => (int) $p->price_pence ?: null, 'product' => (int) $p->id, 'match' => $match];
        }
        $out = [];
        foreach ($groups as $tab => $kinds) {
            foreach ($kinds as $accessory => $mine) {
                $list = [];
                foreach (config("ra_accessory_prices.rows.$tab")[$accessory] ?? [] as $type) {
                    $key = self::key($accessory, $type);
                    foreach ($mine as $i => $x) if ($x['match'] === $key) { $list[] = $x; unset($mine[$i]); }
                    if (!isset($have[$key])) $list[] = ['ref' => $key, 'tab' => $tab, 'accessory' => $accessory, 'type' => $type, 'name' => "$accessory $type", 'price' => null, 'product' => null, 'match' => $key];
                }
                foreach ([...$list, ...array_values($mine)] as $x) {
                    // Two of the shop's own that are the same kind and type are told apart by their names.
                    $x['show'] = $x['type'] === null || ($x['product'] && ($have[$x['match']] ?? 0) > 1) ? $x['name'] : $x['type'];
                    $out[] = $x;
                }
            }
        }
        return $out;
    }

    /** Every accessory on offer to this shop: ['seller', 'name' of the seller, 'item', 'pence', 'in' stock]. With $only, that trader's and nobody else's. */
    public static function offers(int $shop, ?int $only = null, ?callable $want = null): iterable
    {
        $words = ['charg', 'plug', 'adapt', 'power', 'cable', 'lead', 'case', 'cover', 'protector', 'glass', 'ear', 'buds', 'airpod', 'head', 'speaker', 'holder', 'mount'];
        $like = fn ($q, string $c) => $q->where(function ($w) use ($c, $words) { foreach ($words as $x) $w->orWhere($c, 'like', "%$x%"); });
        foreach (RaPartSellers::links($shop) as $l) {
            if ($only ? (int) $l->trader_shop_id !== $only : !in_array('accessory', RaTradeBuying::available($l), true)) continue;
            $ids = DB::table('ra_products')->where('ra_shop_id', $l->trader_shop_id)->where('is_active', true)->tap(fn ($q) => $like($q, 'name'))->orderBy('id')->limit(4000)->get(['id', 'name'])
                ->filter(fn ($p) => !$want || $want($p->name))->pluck('id');
            foreach ($ids->chunk(300) as $some) foreach (RaTradeBuying::catalogue($l, null, $some->all()) as $p) if ($p->unit_pence > 0 && $p->line === 'accessory')
                yield ['seller' => 't'.$l->trader_shop_id, 'name' => $l->trader_name, 'item' => $p->name, 'pence' => (int) $p->unit_pence, 'in' => (bool) $p->in_stock];
        }
        if (!$only && RaSupplierCatalogue::available())
            foreach (DB::table('ra_supplier_catalogue_items as i')->join('ra_po_suppliers as s', fn ($j) => $j->on('s.id', '=', 'i.ra_po_supplier_id')->on('s.ra_shop_id', '=', 'i.ra_shop_id'))
                ->where('i.ra_shop_id', $shop)->where('i.active', 1)->where('i.cost_pence', '>', 0)->tap(fn ($q) => $like($q, 'i.name'))->orderBy('i.id')->limit(4000)->get(['i.*', 's.name as supplier']) as $p)
                if (!$want || $want($p->name)) yield ['seller' => 's'.$p->ra_po_supplier_id, 'name' => $p->supplier, 'item' => $p->name, 'pence' => (int) $p->cost_pence, 'in' => $p->stock_status !== 'out'];
    }

    /** Sellers' prices: [match key => [seller key => ['pence', 'stock', 'name', 'item']]], the cheapest in stock from each seller. */
    public static function trade(int $shop, array $rows): array
    {
        $want = array_flip(array_filter(array_column($rows, 'match')));
        if (!$want) return [];
        $models = self::models($shop);
        $out = [];
        $words = ['charg', 'plug', 'adapt', 'power', 'cable', 'lead', 'case', 'cover', 'protector', 'glass', 'ear', 'buds', 'airpod', 'head', 'speaker'];
        $like = fn ($q, string $c) => $q->where(function ($w) use ($c, $words) { foreach ($words as $x) $w->orWhere($c, 'like', "%$x%"); });
        $match = fn (string $name) => ($k = self::kind($name, $models)) && $k[2] !== null && isset($want[$key = self::key($k[1], $k[2])]) ? $key : null;
        $add = function (string $key, string $seller, array $x) use (&$out) {
            $old = $out[$key][$seller] ?? null;
            if (!$old || [$x['stock'] === 'out', $x['pence']] < [$old['stock'] === 'out', $old['pence']]) $out[$key][$seller] = $x;
        };
        foreach (RaPartSellers::links($shop) as $l) {
            $ids = DB::table('ra_products')->where('ra_shop_id', $l->trader_shop_id)->where('is_active', true)->tap(fn ($q) => $like($q, 'name'))->orderBy('id')->limit(4000)->get(['id', 'name'])
                ->filter(fn ($p) => $match($p->name))->pluck('id');
            foreach ($ids->chunk(300) as $some) foreach (RaTradeBuying::catalogue($l, null, $some->all()) as $p) if ($p->unit_pence > 0 && ($key = $match($p->name)))
                $add($key, 't'.$l->trader_shop_id, ['pence' => (int) $p->unit_pence, 'stock' => $p->in_stock ? 'in' : 'out', 'name' => $l->trader_name, 'item' => $p->name]);
        }
        if (RaSupplierCatalogue::available())
            foreach (DB::table('ra_supplier_catalogue_items as i')->join('ra_po_suppliers as s', fn ($j) => $j->on('s.id', '=', 'i.ra_po_supplier_id')->on('s.ra_shop_id', '=', 'i.ra_shop_id'))
                ->where('i.ra_shop_id', $shop)->where('i.active', 1)->where('i.cost_pence', '>', 0)->tap(fn ($q) => $like($q, 'i.name'))->orderBy('i.id')->limit(4000)->get(['i.*', 's.name as supplier']) as $p)
                if ($key = $match($p->name)) $add($key, 's'.$p->ra_po_supplier_id, ['pence' => (int) $p->cost_pence, 'stock' => $p->stock_status === 'out' ? 'out' : 'in', 'name' => $p->supplier, 'item' => $p->name]);
        return $out;
    }

    /** Saves one price and returns the row's ref, which changes when a usual accessory becomes the shop's own product. */
    public static function save(int $shop, int $user, string $ref, int $pence): string
    {
        $no = fn (string $why) => throw ValidationException::withMessages(['value' => $why]);
        if ($pence < 1) $no('Enter a price like 15 or 14.99.');
        return DB::transaction(function () use ($shop, $user, $ref, $pence, $no) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first();
            if (preg_match('/^p(\d{1,18})$/D', $ref, $m)) {
                $p = self::products($shop)->where('p.id', (int) $m[1])->first(['p.id', 'p.price_pence']) ?? $no('That accessory is not on your list any more. Refresh the page.');
                DB::table('ra_products')->where('ra_shop_id', $shop)->where('id', $p->id)->update(['price_pence' => $pence, 'updated_at' => now()]);
                $id = (int) $p->id;
            } else {
                $usual = null;
                foreach (config('ra_accessory_prices.rows') as $kinds) foreach ($kinds as $accessory => $types) foreach ($types as $type) if (self::key($accessory, $type) === $ref) $usual = [$accessory, $type];
                $usual ?? $no('That accessory is not on the list. Refresh the page.');
                // Pressed twice, or priced on another screen meanwhile: use the one that is there now.
                foreach (self::rows($shop) as $x) if ($x['match'] === $ref && $x['product']) return self::save($shop, $user, $x['ref'], $pence);
                $id = self::create($shop, $usual[0], $usual[1], $pence);
            }
            DB::table('ra_audit_logs')->insert(['ra_shop_id' => $shop, 'actor_id' => $user, 'action' => 'price_grid.accessory', 'details' => json_encode(['product_id' => $id, 'price_pence' => $pence, 'old_pence' => isset($p) ? (int) $p->price_pence : null]), 'created_at' => now(), 'updated_at' => now()]);
            return 'p'.$id;
        }, 3);
    }

    /** An accessory with no stock, not on the website. */
    private static function create(int $shop, string $accessory, string $type, int $pence): int
    {
        $base = mb_substr('ACC-'.strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/', '-', "$accessory $type"), '-')), 0, 90);
        for ($sku = $base, $n = 2; DB::table('ra_products')->where('ra_shop_id', $shop)->where('sku', $sku)->exists();) $sku = $base.'-'.$n++;
        $vat = (int) (self::products($shop)->groupBy('p.vat_bps')->orderByRaw('COUNT(*) DESC')->value('p.vat_bps') ?? 2000);
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $type === 'Any model' ? $accessory : "$accessory $type", 'sku' => $sku, 'category' => 'Accessories', 'barcode' => null, 'price_pence' => $pence, 'cost_pence' => 0,
            'vat_bps' => $vat, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop, 'product_id' => $id, 'channel' => 'accessories', 'accessory_type' => $accessory, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }
}
