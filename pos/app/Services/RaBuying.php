<?php

namespace App\Services;

use App\Support\RaShopFeatures;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Buying tools (switch buying-tools): reorder low stock, order values, suppliers and supplier returns. Never changes stock. */
final class RaBuying
{
    public const MAX_LINES = 50;

    public static function enabled(int $shop): bool
    {
        return Schema::hasTable('ra_purchase_order_extras') && RaShopFeatures::allows($shop, 'buying-tools');
    }

    /** What each order comes to, with VAT: id => [total, paid, owed]. Only a sent order is owed. */
    public static function values(Collection $orders): array
    {
        if ($orders->isEmpty()) return [];
        $ids = $orders->pluck('id');
        $lines = DB::table('ra_purchase_order_lines')->whereIn('ra_purchase_order_id', $ids)->get(['ra_purchase_order_id as o', 'quantity', 'unit_cost_pence', 'vat_bps'])->groupBy('o');
        $extra = DB::table('ra_purchase_order_extras')->whereIn('ra_purchase_order_id', $ids)->get()->keyBy('ra_purchase_order_id');
        $out = [];
        foreach ($orders as $o) {
            $x = $extra->get($o->id);
            $t = $lines->get($o->id, collect())->sum(fn ($l) => ($n = $l->quantity * $l->unit_cost_pence) + (int) round($n * $l->vat_bps / 10000));
            $t = max(0, (int) $t + (int) ($x->shipping_pence ?? 0) - (int) ($x->discount_pence ?? 0));
            $out[$o->id] = [$t, (int) ($x->paid_pence ?? 0), $o->status === 'submitted' ? max(0, $t - (int) ($x->paid_pence ?? 0)) : 0];
        }
        return $out;
    }

    /** Cards above the order list: key => [label, count, pence|null, hint] */
    public static function cards(int $shop, array $branches): array
    {
        $all = DB::table('ra_purchase_orders')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('status', ['draft', 'submitted'])->orderByDesc('id')->limit(500)->get();
        $v = self::values($all);
        $sent = $all->where('status', 'submitted');
        $f = app(RaPurchaseOrderPresentation::class)->fulfilment($shop, $sent);
        $waiting = $sent->filter(fn ($o) => ($f[$o->id]['receipt_remaining'] ?? 0) > 0);
        $today = RaEstimates::today();
        $late = $waiting->filter(fn ($o) => !empty($o->expected_delivery_on) && substr((string) $o->expected_delivery_on, 0, 10) < $today);
        $owed = $sent->filter(fn ($o) => $v[$o->id][2] > 0);
        $sum = fn ($c, $i) => $c->sum(fn ($o) => $v[$o->id][$i]);
        return ['draft' => ['Drafts', $all->where('status', 'draft')->count(), $sum($all->where('status', 'draft'), 0)], 'waiting' => ['On the way', $waiting->count(), $sum($waiting, 0)], 'late' => ['Late', $late->count(), $sum($late, 0)], 'owed' => ['To pay', $owed->count(), $sum($owed, 2)]];
    }

    /** Products at or under their reorder level in one branch, with what is already on order and a suggested number. */
    public static function low(int $shop, int $branch): Collection
    {
        $rows = DB::table('ra_stock_thresholds as t')->join('ra_products as p', 'p.id', '=', 't.ra_product_id')->leftJoin('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 't.ra_product_id')->on('s.ra_branch_id', '=', 't.ra_branch_id'))
            ->where('t.ra_shop_id', $shop)->where('t.ra_branch_id', $branch)->where('t.minimum_quantity', '>', 0)->where('p.is_active', 1)->whereRaw('COALESCE(s.quantity,0) <= t.minimum_quantity')
            ->orderByRaw('COALESCE(s.quantity,0)')->orderBy('p.name')->limit(200)->selectRaw('p.id, p.name, p.sku, p.cost_pence, COALESCE(s.quantity,0) as n, t.minimum_quantity as least')->get();
        if ($rows->isEmpty()) return $rows;
        $lines = DB::table('ra_purchase_order_lines as l')->join('ra_purchase_orders as o', 'o.id', '=', 'l.ra_purchase_order_id')->join('ra_po_suppliers as v', 'v.id', '=', 'o.ra_po_supplier_id')->where('o.ra_shop_id', $shop)->where('o.status', '!=', 'cancelled')
            ->whereIn('l.ra_product_id', $rows->pluck('id'))->orderBy('l.id')->get(['l.id', 'l.ra_product_id', 'l.quantity', 'l.unit_cost_pence', 'o.ra_branch_id', 'v.id as supplier_id', 'v.name as supplier']);
        $got = DB::table('ra_goods_receipts')->where('ra_shop_id', $shop)->whereIn('ra_purchase_order_line_id', $lines->pluck('id'))->groupBy('ra_purchase_order_line_id')->selectRaw('ra_purchase_order_line_id as id, SUM(quantity) as n')->pluck('n', 'id');
        foreach ($rows as $r) {
            $mine = $lines->where('ra_product_id', $r->id);
            $r->coming = (int) $mine->where('ra_branch_id', $branch)->sum(fn ($l) => max(0, $l->quantity - (int) ($got[$l->id] ?? 0)));
            $last = $mine->last();
            $r->supplier = $last->supplier ?? null; $r->supplier_id = $last->supplier_id ?? null;
            $r->cost = (int) ($last->unit_cost_pence ?? $r->cost_pence);
            $r->suggest = max(0, 2 * $r->least - (int) $r->n - $r->coming);
        }
        return $rows;
    }

    /** Put items on a new draft, or add them to a draft. An item already on it gets the extra quantity. */
    public static function order(int $shop, int $user, int $branch, int $supplier, ?int $draft, array $items): int
    {
        return DB::transaction(function () use ($shop, $user, $branch, $supplier, $draft, $items) {
            $products = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->whereIn('id', array_keys($items))->get()->keyBy('id');
            if ($products->count() !== count($items)) throw ValidationException::withMessages(['items' => 'A product is no longer for sale. Reload the page.']);
            if ($draft) {
                $o = DB::table('ra_purchase_orders')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('id', $draft)->lockForUpdate()->first();
                if (!$o || $o->status !== 'draft') throw ValidationException::withMessages(['draft' => 'That order is no longer a draft. Choose another.']);
                DB::table('ra_purchase_orders')->where('id', $draft)->update(['updated_at' => now()]);
            } else {
                $draft = DB::table('ra_purchase_orders')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_po_supplier_id' => $supplier, 'created_by' => $user, 'status' => 'draft', 'reference' => 'TMP-'.bin2hex(random_bytes(12)), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_purchase_orders')->where('id', $draft)->update(['reference' => 'PO-'.str_pad((string) $draft, 6, '0', STR_PAD_LEFT)]);
            }
            $on = DB::table('ra_purchase_order_lines')->where('ra_purchase_order_id', $draft)->get()->keyBy('ra_product_id');
            if ($on->count() + count(array_diff_key($items, $on->all())) > self::MAX_LINES) throw ValidationException::withMessages(['items' => 'An order can hold '.self::MAX_LINES.' products. Choose fewer, or start another order.']);
            foreach ($items as $id => [$qty, $cost]) {
                if ($l = $on->get($id)) DB::table('ra_purchase_order_lines')->where('id', $l->id)->update(['quantity' => min(100000, $l->quantity + $qty), 'unit_cost_pence' => $cost, 'updated_at' => now()]);
                else DB::table('ra_purchase_order_lines')->insert(['ra_purchase_order_id' => $draft, 'ra_product_id' => $id, 'product_name' => $products[$id]->name, 'sku' => $products[$id]->sku, 'quantity' => $qty, 'unit_cost_pence' => $cost, 'vat_bps' => $products[$id]->vat_bps, 'created_at' => now(), 'updated_at' => now()]);
            }
            RaEstimates::log($shop, $user, 'po.low_stock_added', ['po_id' => $draft, 'products' => array_keys($items)]);
            return $draft;
        }, 3);
    }
}
