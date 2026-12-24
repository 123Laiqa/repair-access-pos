<?php

namespace App\Services\RepairPrices;

use App\Services\{RaSupplierCatalogue, RaTradeBuying, RaTradeInvites};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{Cache, DB};
use Illuminate\Validation\ValidationException;

/**
 * Parts sellers' prices for the repair price sheet. A seller is either a trade supplier connected to the shop in the POS (an order goes to
 * them there and then) or a supplier whose price list the shop loaded (the part goes on a draft purchase order, which the shop sends itself).
 */
final class RaPartSellers
{
    /** @return array<int, array{key: string, name: string}> the same seller keeps the same Trade column on every row */
    public static function sellers(int $shop): array
    {
        $out = [];
        foreach (self::links($shop) as $l) $out[] = ['key' => 't'.$l->trader_shop_id, 'name' => $l->trader_name];
        if (RaSupplierCatalogue::available()) foreach (DB::table('ra_po_suppliers as s')->where('s.ra_shop_id', $shop)
            ->whereExists(fn ($e) => $e->from('ra_supplier_catalogue_items as i')->whereColumn('i.ra_po_supplier_id', 's.id')->where('i.ra_shop_id', $shop)->where('i.active', 1))->orderBy('s.id')->get(['s.id', 's.name']) as $s)
            $out[] = ['key' => 's'.$s->id, 'name' => $s->name];
        return $out;
    }

    private static function links(int $shop): Collection
    {
        if (!RaTradeBuying::enabled()) return collect();
        return RaTradeInvites::links($shop)->filter(fn ($l) => RaTradeInvites::isTrader((int) $l->trader_shop_id) && RaTradeBuying::available($l))->values();
    }

    /**
     * Parts that fit these models: [model id => [kind => [part, ...]]], in stock and cheapest first.
     * @param Collection $all every model of the shop, so a part for a "Pro Max" is never offered for the "Pro"
     */
    public static function parts(int $shop, Collection $models, Collection $all): array
    {
        if ($models->isEmpty()) return [];
        $names = $all->mapWithKeys(fn ($m) => [$m->id => self::plain(RaRepairPriceSheet::modelKey($m->brand, $m->model))])->filter()->all();
        $want = array_intersect_key($names, $models->pluck('id', 'id')->all());
        $like = function ($q, array $columns) use ($want) {
            $q->where(function ($w) use ($want, $columns) {
                foreach (array_unique($want) as $n) foreach ($columns as $c) $w->orWhere($c, 'like', '%'.str_replace(['\\', '%', '_', ' '], ['\\\\', '\\%', '\\_', '%'], $n).'%');
            });
        };
        $out = [];
        $add = function (string $text, array $part) use (&$out, $names, $want) {
            if (!$kind = RaRepairPriceSheet::kind($part['part'])) return;
            foreach (self::fits($text, $names) as $id) if (isset($want[$id])) $out[$id][$kind][] = $part;
        };
        foreach (self::links($shop) as $l) {
            $ids = DB::table('ra_products')->where('ra_shop_id', $l->trader_shop_id)->where('is_active', true)->tap(fn ($q) => $like($q, ['name']))->orderBy('id')->limit(4000)->get(['id', 'name'])
                ->filter(fn ($p) => RaRepairPriceSheet::kind($p->name) && array_intersect_key(array_flip(self::fits($p->name, $names)), $want))->pluck('id');
            // The trade catalogue decides what this shop may see and at which price; it answers for up to 300 at a time.
            foreach ($ids->chunk(300) as $some) foreach (RaTradeBuying::catalogue($l, null, $some->all()) as $p) if ($p->unit_pence > 0)
                $add($p->name, ['id' => 't'.$l->trader_shop_id.'-'.$p->id, 'seller' => 't'.$l->trader_shop_id, 'name' => $l->trader_name, 'part' => $p->name, 'pence' => $p->unit_pence, 'stock' => $p->in_stock ? 'in' : 'out']);
        }
        if (RaSupplierCatalogue::available())
            foreach (DB::table('ra_supplier_catalogue_items as i')->join('ra_po_suppliers as s', fn ($j) => $j->on('s.id', '=', 'i.ra_po_supplier_id')->on('s.ra_shop_id', '=', 'i.ra_shop_id'))
                ->where('i.ra_shop_id', $shop)->where('i.active', 1)->where('i.cost_pence', '>', 0)->tap(fn ($q) => $like($q, ['i.name', 'i.compatible']))->orderBy('i.id')->limit(4000)->get(['i.*', 's.name as supplier']) as $p)
                $add($p->name.' | '.$p->compatible, ['id' => 's'.$p->ra_po_supplier_id.'-'.$p->id, 'seller' => 's'.$p->ra_po_supplier_id, 'name' => $p->supplier, 'part' => $p->name, 'pence' => (int) $p->cost_pence,
                    'stock' => ['in_stock' => 'in', 'low' => 'low', 'out' => 'out'][$p->stock_status] ?? 'ask']);
        foreach ($out as &$kinds) foreach ($kinds as &$parts) usort($parts, fn ($a, $b) => [$a['stock'] === 'out', $a['pence'], $a['id']] <=> [$b['stock'] === 'out', $b['pence'], $b['id']]);
        return $out;
    }

    /** Parts already on an open order: waiting for a trade supplier's answer, or on a draft the shop hasn't sent. [part id => what to show] */
    public static function onOrder(int $shop, array $parts): array
    {
        $out = [];
        foreach ($parts as $id) {
            if (!preg_match('/^([ts])(\d+)-(\d+)$/D', $id, $m)) continue;
            if ($m[1] === 't') {
                $o = DB::table('ra_trade_orders as o')->join('ra_trade_order_lines as l', 'l.trade_order_id', '=', 'o.id')->where('o.buyer_shop_id', $shop)->where('o.trader_shop_id', $m[2])
                    ->where('o.status', 'requested')->where('l.ra_product_id', $m[3])->max('o.id');
                if ($o) $out[$id] = self::sent((int) $o);
            } else {
                $o = DB::table('ra_purchase_orders as o')->join('ra_purchase_order_lines as l', 'l.ra_purchase_order_id', '=', 'o.id')->join('ra_supplier_catalogue_items as i', 'i.ra_product_id', '=', 'l.ra_product_id')
                    ->where('o.ra_shop_id', $shop)->where('o.status', 'draft')->where('o.ra_po_supplier_id', $m[2])->where('i.ra_shop_id', $shop)->where('i.id', $m[3])->max('o.id');
                if ($o) $out[$id] = self::listed((int) $o);
            }
        }
        return $out;
    }

    private static function sent(int $order): array
    {
        return ['sent' => true, 'message' => 'Order '.RaTradeBuying::ref($order).' sent', 'url' => route('ra.trade-buying.sent')];
    }

    private static function listed(int $order): array
    {
        return ['sent' => false, 'message' => 'On your order list, not sent yet', 'url' => route('ra.po.show', $order)];
    }

    private static function plain(string $s): string
    {
        return trim(preg_replace('/[^a-z0-9+]+/', ' ', mb_strtolower($s)));
    }

    /** The models a part's name says it fits. Longer names are taken first, and "iPhone 17 Pro Max" never counts as "iPhone 17 Pro". */
    public static function fits(string $text, array $names): array
    {
        $t = ' '.self::plain(str_replace([',', '/', '|', '&', ';'], ' + ', $text)).' ';
        uasort($names, fn ($a, $b) => strlen($b) <=> strlen($a));
        $hit = [];
        $more = '(?! (?:pro|max|plus|ultra|mini|lite|fe|air|xl|fold|flip|neo|edge|se|e|\d+(?:st|nd|rd|th) gen)\b)';
        foreach (array_unique($names) as $n) {
            $p = '/(?<= )'.preg_quote($n, '/').'(?= )'.$more.'/';
            if (!preg_match($p, $t)) continue;
            $t = preg_replace($p, '#', $t);
            array_push($hit, ...array_keys($names, $n, true));
        }
        return $hit;
    }

    /** Orders one part. The price shown must still be the price. Pressing twice orders once. */
    public static function buy(object $u, string $part, int $qty, int $shown, string $key, ?int $branch): array
    {
        $shop = (int) $u->ra_shop_id;
        if (!preg_match('/^([ts])(\d{1,12})-(\d{1,12})$/D', $part, $m)) abort(404);
        $changed = fn (int $now) => $now !== $shown ? throw ValidationException::withMessages(['part' => 'The price is now £'.number_format($now / 100, 2).'. Refresh the page and look again. Nothing was ordered.']) : null;
        if ($m[1] === 't') {
            $l = self::links($shop)->firstWhere('trader_shop_id', (int) $m[2]);
            $p = $l ? RaTradeBuying::catalogue($l, null, [(int) $m[3]])->first() : null;
            if (!$p || !$p->in_stock) throw ValidationException::withMessages(['part' => 'This part is not available any more. Nothing was ordered.']);
            $changed($p->unit_pence);
            $o = app(RaTradeBuying::class)->place($shop, (int) $u->id, ['trader_shop_id' => (int) $m[2], 'request_key' => $key, 'qty' => [(int) $m[3] => $qty]]);
            return self::sent((int) $o->id);
        }
        $p = RaSupplierCatalogue::available() ? DB::table('ra_supplier_catalogue_items')->where('ra_shop_id', $shop)->where('ra_po_supplier_id', $m[2])->where('id', $m[3])->where('active', 1)->first() : null;
        if (!$p || $p->stock_status === 'out') throw ValidationException::withMessages(['part' => 'This part is not available any more. Nothing was ordered.']);
        $changed((int) $p->cost_pence);
        return Cache::lock("ra-part-buy:$shop:$key", 30)->block(10, function () use ($shop, $key, $branch, $p, $qty, $u) {
            if ($done = Cache::get("ra-part-bought:$shop:$key")) return $done;
            $po = RaSupplierCatalogue::draftOrders($shop, (int) $branch, [(int) $p->id => $qty], (int) $u->id)['orders'][0];
            $done = self::listed((int) $po);
            Cache::put("ra-part-bought:$shop:$key", $done, now()->addHour());
            return $done;
        });
    }
}
