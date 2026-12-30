<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\{DB, Schema};

/** What a customer has asked for, before the phones are picked. An order holds no stock back; the bulk sale made from it ticks the lines off. */
final class PhoneOrders
{
    public const MAX = 200;

    public static function on(): bool
    {
        return Schema::hasTable('ra_phone_orders');
    }

    public static function get(int $shop, array $branches, int $id, bool $lock = false): object
    {
        $o = DB::table('ra_phone_orders')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $id)->when($lock, fn ($q) => $q->lockForUpdate())->first() ?? abort(404);
        $o->lines = DB::table('ra_phone_order_lines')->where('ra_phone_order_id', $id)->orderBy('id')->get();
        $o->cur = $o->currency ? [$o->currency, (int) $o->rate_micro] : null;
        return $o;
    }

    /** Saves a new order, or changes one nothing has been picked for yet. */
    public static function save(int $shop, array $branches, int $branch, int $user, ?int $id, array $d): int
    {
        $customer = (int) ($d['customer_id'] ?? 0) ?: null;
        if (!$customer || !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) PhoneTrade::no('Choose the customer from the list.', 'customer');
        $lines = [];
        $cur = Currency::chosen($shop, $d);
        $taxes = PhoneSale::taxes($shop, $branch);
        $names = DB::table('ra_products')->where('ra_shop_id', $shop)->where('is_active', 1)->whereIn('id', array_map(fn ($l) => (int) ($l['i'] ?? 0), $d['lines']))->pluck('name', 'id');
        $goods = 0;
        foreach (array_values($d['lines']) as $n => $l) {
            $at = 'Line '.($n + 1).': ';
            $i = (int) ($l['i'] ?? 0);
            $name = $names[$i] ?? PhoneTrade::no($at.'choose an item from your list.', 'lines');
            $q = (int) ($l['q'] ?? 0);
            if ($q < 1 || $q > 10000) PhoneTrade::no($at.'type how many.', 'lines');
            $p = Currency::minor($l['p'] ?? '') ?? PhoneTrade::no($at.'type a price like 120 or 120.50.', 'lines');
            $tax = $taxes ? ($l['t'] ?? 'standard') : null;
            if ($tax !== null && !isset($taxes[$tax])) PhoneTrade::no($at.'choose the VAT type.', 'lines');
            $goods += Currency::pence($p, $cur) * $q;
            $lines[] = ['ra_product_id' => $i, 'name' => $name, 'quantity' => $q, 'price_minor' => $p, 'tax' => $tax, 'created_at' => now(), 'updated_at' => now()];
        }
        if (!$lines) PhoneTrade::no('Add at least one item.', 'lines');
        if (count($lines) > self::MAX) PhoneTrade::no('One order can hold up to '.self::MAX.' lines.', 'lines');
        $off = trim((string) ($d['discount'] ?? ''));
        $kind = ($d['discount_type'] ?? '') === 'percent' ? 'percent' : 'pounds';
        $less = 0;
        if ($off !== '') {
            if ($kind === 'percent') $less = preg_match('/^\d{1,2}(\.\d{1,2})?$/D', $off) ? intdiv($goods * (int) round((float) $off * 100) + 5000, 10000) : PhoneTrade::no('Type a discount from 0 to 99.99%.', 'discount');
            else $less = Currency::pence(Currency::minor($off) ?? PhoneTrade::no('Type the discount like 10 or 10.50.', 'discount'), $cur);
            if ($less >= $goods) PhoneTrade::no('The discount must be less than the total.', 'discount');
        }
        $row = ['ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'ordered_on' => $d['ordered_on'], 'sale_type' => $d['sale_type'] ?? null, 'note' => trim(mb_substr((string) ($d['note'] ?? ''), 0, 1000)) ?: null, 'discount' => $off ?: null, 'discount_type' => $kind,
            'currency' => $cur[0] ?? null, 'rate_micro' => $cur[1] ?? null, 'quantity' => array_sum(array_column($lines, 'quantity')), 'goods_pence' => $goods, 'off_pence' => $less, 'updated_at' => now()];
        return DB::transaction(function () use ($shop, $branches, $user, $id, $d, $row, $lines) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if ($id) {
                $o = self::get($shop, $branches, $id, true);
                if ($o->status !== 'open' || $o->lines->sum('picked')) PhoneTrade::no('Phones have already gone out on this order, so it can\'t be changed. Close it and make a new one for the rest.', 'lines');
                DB::table('ra_phone_orders')->where('id', $id)->update($row);
                DB::table('ra_phone_order_lines')->where('ra_phone_order_id', $id)->delete();
            } else {
                if ($was = DB::table('ra_phone_orders')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->value('id')) return (int) $was; // pressed twice
                $id = DB::table('ra_phone_orders')->insertGetId($row + ['ra_shop_id' => $shop, 'user_id' => $user, 'request_key' => $d['request_key'], 'created_at' => now()]);
            }
            DB::table('ra_phone_order_lines')->insert(array_map(fn ($l) => ['ra_phone_order_id' => $id] + $l, $lines));
            PhoneTrade::audit($shop, $user, 'phones.order_saved', ['order' => $id, 'lines' => count($lines), 'quantity' => $row['quantity']]);
            return (int) $id;
        }, 3);
    }

    /** Finishes an order without the rest of its phones, takes it off when nothing went out, or opens it again. */
    public static function state(int $shop, array $branches, int $user, int $id, bool $open): string
    {
        return DB::transaction(function () use ($shop, $branches, $user, $id, $open) {
            $o = self::get($shop, $branches, $id, true);
            $now = $open ? 'open' : ($o->lines->sum('picked') ? 'done' : 'cancelled');
            if ($open && $o->lines->every(fn ($l) => $l->picked >= $l->quantity)) PhoneTrade::no('Everything on this order has gone out.', 'order');
            if ($o->status !== $now) {
                DB::table('ra_phone_orders')->where('id', $id)->update(['status' => $now, 'done_at' => $open ? null : now(), 'updated_at' => now()]);
                PhoneTrade::audit($shop, $user, 'phones.order_'.$now, ['order' => $id]);
            }
            return $now;
        }, 3);
    }

    /** Products that answer each line. A line without a grade or colour takes any. @return array<int, list<int>> line id => product ids */
    public static function answers(int $shop, $lines): array
    {
        $k = DB::table('ra_phone_products')->where('ra_shop_id', $shop)->whereIn('ra_product_id', $lines->pluck('ra_product_id'))->get()->keyBy('ra_product_id');
        $out = [];
        foreach ($lines as $l) {
            $out[$l->id] = [(int) $l->ra_product_id];
            if (!($p = $k->get($l->ra_product_id)) || ($p->grade && $p->colour)) continue;
            $q = DB::table('ra_phone_products')->where('ra_shop_id', $shop)->where('make', $p->make)->where('model', $p->model);
            foreach (['capacity', 'specs'] as $c) $q->where(fn ($w) => $p->$c === null ? $w->whereNull($c) : $w->where($c, $p->$c));
            foreach (['grade', 'colour'] as $c) if ($p->$c) $q->where($c, $p->$c);
            $out[$l->id] = $q->pluck('ra_product_id')->push($l->ra_product_id)->map(fn ($v) => (int) $v)->unique()->values()->all();
        }
        return $out;
    }

    /** The order as the sale page needs it. */
    public static function forSale(int $shop, array $branches, int $id): array
    {
        $o = self::get($shop, $branches, $id);
        if ($o->status !== 'open') PhoneTrade::no('This order is finished. Open it again first.', 'order');
        $ids = self::answers($shop, $o->lines);
        $first = !$o->lines->sum('picked');
        $other = DB::table('ra_products as p')->join('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_branch_id', $o->ra_branch_id))->where('p.ra_shop_id', $shop)->where('p.serialized', 0)->where('s.quantity', '>', 0)->whereIn('p.id', $o->lines->pluck('ra_product_id'))->get(['p.id', 'p.cost_pence', 's.quantity', 's.box_number', 's.row_number'])->keyBy('id');
        $at = (string) DB::table('ra_branches')->where('id', $o->ra_branch_id)->value('name');
        return (\App\Services\TradeSite\Orders::forSale($shop, $id) ?? []) + ['id' => (int) $o->id, 'branch' => (int) $o->ra_branch_id, 'customer' => $o->ra_customer_id, 'note' => $o->note, 'sale_type' => $o->sale_type, 'currency' => $o->currency, 'rate' => Currency::rate((int) $o->rate_micro),
            'discount' => $first || $o->discount_type === 'percent' ? $o->discount : null, 'discount_type' => $o->discount_type,
            'lines' => $o->lines->map(fn ($l) => ['name' => $l->name, 'left' => max(0, $l->quantity - $l->picked), 'p' => (int) $l->price_minor, 'g' => Currency::pence((int) $l->price_minor, $o->cur), 'tax' => $l->tax, 'ids' => $ids[$l->id]])->all(),
            // Things without an IMEI go straight on the sale, as many as there are.
            'ready' => $o->lines->filter(fn ($l) => $l->quantity > $l->picked && isset($other[$l->ra_product_id]))->map(fn ($l) => ['i' => (int) $l->ra_product_id, 'name' => $l->name, 'detail' => '', 'info' => '', 'at' => PhoneSale::spot($at, $other[$l->ra_product_id]->box_number, $other[$l->ra_product_id]->row_number), 'max' => (int) $other[$l->ra_product_id]->quantity,
                'q' => min($l->quantity - $l->picked, (int) $other[$l->ra_product_id]->quantity), 'p' => (int) $l->price_minor, 'cost' => $other[$l->ra_product_id]->cost_pence === null ? null : (int) $other[$l->ra_product_id]->cost_pence, 'tax' => $l->tax ?? 'standard'])->values()->all()];
    }

    /** Ticks off what a sale took out. Called inside the sale's own transaction. */
    public static function sold(int $shop, int $branch, int $user, int $id, int $sale): void
    {
        $o = self::get($shop, [$branch], $id, true);
        if ($o->status !== 'open') PhoneTrade::no('This order is already finished. Open it again first, or start a new sale.', 'order');
        $ids = self::answers($shop, $o->lines);
        // Exact lines first, so "any colour" is left for the others.
        $order = $o->lines->sortBy(fn ($l) => count($ids[$l->id]))->values();
        foreach (DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->groupBy('ra_product_id')->selectRaw('ra_product_id, SUM(quantity) as n')->pluck('n', 'ra_product_id') as $product => $n) foreach ($order as $l) {
            $take = min((int) $n, $l->quantity - $l->picked);
            if ($take < 1 || !in_array((int) $product, $ids[$l->id], true)) continue;
            $l->picked += $take; $n -= $take;
            DB::table('ra_phone_order_lines')->where('id', $l->id)->update(['picked' => $l->picked, 'updated_at' => now()]);
        }
        DB::table('ra_phone_order_sales')->insert(['ra_sale_id' => $sale, 'ra_phone_order_id' => $id, 'created_at' => now()]);
        if ($order->every(fn ($l) => $l->picked >= $l->quantity)) DB::table('ra_phone_orders')->where('id', $id)->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]);
        PhoneTrade::audit($shop, $user, 'phones.order_picked', ['order' => $id, 'sale' => $sale]);
    }

    /** Anything in the shop's products, in stock or not. */
    public static function find(int $shop, int $branch, string $q): array
    {
        $rows = DB::table('ra_products as p')->leftJoin('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_branch_id', $branch))->where('p.ra_shop_id', $shop)->where('p.is_active', 1);
        foreach (preg_split('/\s+/', $q) as $w) $rows->where(fn ($x) => $x->where('p.name', 'like', '%'.addcslashes($w, '%_\\').'%')->orWhere('p.sku', $w)->orWhere('p.barcode', $w));
        return $rows->orderByRaw('CASE WHEN COALESCE(s.quantity, 0) > 0 THEN 0 ELSE 1 END')->orderBy('p.name')->limit(20)->get(['p.id', 'p.name', 'p.price_pence', 's.quantity'])->map(fn ($p) => ['i' => (int) $p->id, 'name' => $p->name, 'p' => (int) $p->price_pence, 'stock' => (int) $p->quantity])->all();
    }
}
