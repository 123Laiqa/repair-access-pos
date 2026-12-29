<?php

namespace App\Services\TradeSite;

use App\Services\Phones\{Accounts, PhoneOrders, PhoneTrade};
use Illuminate\Support\Facades\DB;

/** Checkout holds and orders. An order becomes a normal customer order in the POS, where staff scan the phones and make the sale. */
final class Orders
{
    /** Works on one trade website wait for each other, so two shops can't take the last phone. */
    private static function alone(object $site, \Closure $do): mixed
    {
        return DB::transaction(function () use ($site, $do) {
            DB::table('ra_trade_sites')->where('id', $site->id)->lockForUpdate()->first(['id']);
            return $do();
        }, 3);
    }

    /**
     * What is in the basket, at the server's own prices.
     * @param array<string, mixed> $want line key => how many
     * @return list<array{0: array, 1: int}>
     */
    private static function basket(object $site, object $buyer, array $want): array
    {
        $lines = collect(TradeSite::lines($site, false, (int) $buyer->id))->keyBy('k');
        $out = [];
        foreach ($want as $k => $n) {
            $n = (int) $n;
            if ($n < 1) continue;
            $l = $lines->get((string) $k);
            if (!$l) PhoneTrade::no('Something in your basket has just been sold. Look at your basket and try again.', 'basket');
            if ($n > $l['n']) PhoneTrade::no('We now have '.$l['n'].' of '.$l['model'].' '.$l['st'].' '.$l['col'].'. Change your basket and try again.', 'basket');
            $out[] = [$l, $n];
        }
        if (!$out) PhoneTrade::no('Your basket is empty.', 'basket');
        return $out;
    }

    /** Keeps the phones for this shop while it checks out. */
    public static function hold(object $site, object $buyer, array $want): \DateTimeInterface
    {
        return self::alone($site, function () use ($site, $buyer, $want) {
            $b = self::basket($site, $buyer, $want);
            $until = now()->addMinutes((int) config('ra_trade_site.hold_minutes'));
            DB::table('ra_trade_site_holds')->where('ra_trade_site_id', $site->id)->where(fn ($q) => $q->where('ra_trade_site_buyer_id', $buyer->id)->orWhere('until', '<=', now()))->delete();
            DB::table('ra_trade_site_holds')->insert(array_map(fn ($x) => ['ra_trade_site_id' => $site->id, 'ra_trade_site_buyer_id' => $buyer->id, 'line_key' => $x[0]['k'], 'quantity' => $x[1], 'until' => $until], $b));
            return $until;
        });
    }

    /** Credit already used: what they owe in the POS and website orders on account that have not become a sale yet. */
    public static function creditLeft(object $site, object $buyer): int
    {
        $a = Accounts::forCustomer((int) $site->stock_shop_id, $buyer->ra_customer_id);
        $owed = $a ? max(0, Accounts::balance((int) $site->stock_shop_id, $a)) : 0;
        foreach (DB::table('ra_trade_site_orders as w')->join('ra_phone_orders as o', 'o.id', '=', 'w.ra_phone_order_id')->where('w.ra_trade_site_buyer_id', $buyer->id)->where('w.pay', 'account')->where('o.status', 'open')->get(['w.ship_pence', 'o.id']) as $o) {
            $lines = DB::table('ra_phone_order_lines')->where('ra_phone_order_id', $o->id)->get();
            $owed += $lines->sum(fn ($l) => max(0, $l->quantity - $l->picked) * $l->price_minor) + ($lines->sum('picked') ? 0 : (int) $o->ship_pence);
        }
        return max(0, (int) $buyer->credit_limit_pence - $owed);
    }

    public static function place(object $site, object $buyer, array $d): object
    {
        $shop = (int) $site->stock_shop_id;
        return self::alone($site, function () use ($site, $shop, $buyer, $d) {
            $buyer = DB::table('ra_trade_site_buyers')->where('id', $buyer->id)->lockForUpdate()->first();
            abort_unless($buyer && $buyer->status === 'approved' && $buyer->ra_customer_id, 403, 'Ordering opens when your trade account is approved.');
            if ($was = DB::table('ra_trade_site_orders')->where('request_key', $d['key'])->first()) { abort_unless((int) $was->ra_trade_site_buyer_id === (int) $buyer->id, 404); return $was; } // pressed twice
            [$ship, $pay] = [$d['ship'], $d['pay']];
            if (empty($site->set['ship'][$ship])) PhoneTrade::no('Choose how you want your order.', 'ship');
            if (empty($site->set['pays'][$pay]) || ($pay === 'account' && !$buyer->on_account)) PhoneTrade::no('Choose how you want to pay.', 'pay');
            $b = self::basket($site, $buyer, $d['basket']);
            $goods = array_sum(array_map(fn ($x) => $x[0]['p'] * $x[1], $b));
            $cost = (int) ($site->set['cost'][$ship] ?? 0);
            // The page shows a total before the button. If a price changed since, the shop has to see the new one first.
            if ((int) $d['total'] !== $goods + $cost) PhoneTrade::no('A price has just changed. Look at the new total, then place your order.', 'total');
            if ($goods < (int) $buyer->min_order_pence) PhoneTrade::no('Your minimum order is '.PhoneTrade::money((int) $buyer->min_order_pence).'.', 'basket');
            if ($pay === 'account' && $goods + $cost > self::creditLeft($site, $buyer)) PhoneTrade::no('This is over your credit limit. Choose another way to pay, or take something out.', 'pay');
            $po = PhoneTrade::clean($d['po'] ?? '', 60);
            $note = implode("\n", array_filter(['Trade website order. '.TradeSite::SHIPS[$ship].($cost ? ', '.PhoneTrade::money($cost) : '').'. '.TradeSite::PAYS[$pay].'.', $po !== '' ? 'Their order number: '.$po : '', $ship === 'collect' ? '' : 'Send to: '.$buyer->address]));
            $order = PhoneOrders::save($shop, [(int) $site->ra_branch_id], (int) $site->ra_branch_id, self::user($site), null, ['customer_id' => $buyer->ra_customer_id, 'ordered_on' => now('Europe/London')->toDateString(), 'sale_type' => 'Wholesale', 'note' => $note, 'request_key' => $d['key'],
                'lines' => array_map(fn ($x) => ['i' => $x[0]['i'], 'q' => $x[1], 'p' => number_format($x[0]['p'] / 100, 2, '.', ''), 't' => $x[0]['tax']], $b)]);
            $id = DB::table('ra_trade_site_orders')->insertGetId(['ra_trade_site_id' => $site->id, 'ra_shop_id' => $shop, 'ra_trade_site_buyer_id' => $buyer->id, 'ra_phone_order_id' => $order, 'request_key' => $d['key'], 'ship' => $ship, 'ship_pence' => $cost, 'goods_pence' => $goods, 'pay' => $pay, 'po' => $po ?: null, 'stage' => 'placed',
                'lines' => json_encode(array_map(fn ($x) => ['name' => $x[0]['model'], 'col' => $x[0]['col'], 'st' => $x[0]['st'], 'g' => $x[0]['g'], 'n' => $x[1], 'p' => $x[0]['p'], 'vat' => TradeSite::vat($site, $x[0]['tax'])], $b)), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_trade_site_holds')->where('ra_trade_site_buyer_id', $buyer->id)->delete();
            Buyers::tell($site, $buyer, 'We have your order '.self::ref($id), 'We have your order for '.PhoneTrade::money($goods + $cost).'. You can follow it in your dashboard.');
            return DB::table('ra_trade_site_orders')->find($id);
        });
    }

    /** A website order has no member of staff behind it, so it is written under the shop's owner. */
    private static function user(object $site): int
    {
        return (int) (DB::table('users')->where('ra_shop_id', $site->stock_shop_id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->value('id') ?? PhoneTrade::no('This shop can\'t take orders right now. Please call us.', 'basket'));
    }

    public static function ref(int $id): string
    {
        return 'T-'.(1000 + $id);
    }

    private static function query(object $site)
    {
        return DB::table('ra_trade_site_orders as w')->join('ra_phone_orders as o', 'o.id', '=', 'w.ra_phone_order_id')->join('ra_trade_site_buyers as b', 'b.id', '=', 'w.ra_trade_site_buyer_id')->where('w.ra_trade_site_id', $site->id)
            ->select(['w.*', 'o.status', 'o.quantity', 'b.business', 'b.contact', 'b.phone', DB::raw('(SELECT COALESCE(SUM(l.picked), 0) FROM ra_phone_order_lines l WHERE l.ra_phone_order_id = o.id) as picked')]);
    }

    public static function all(object $site, int $limit = 100): \Illuminate\Support\Collection
    {
        return self::query($site)->orderByDesc('w.id')->limit($limit)->get();
    }

    /** One shop's own orders, for its dashboard. */
    public static function mine(object $site, object $buyer): array
    {
        $rows = self::query($site)->where('w.ra_trade_site_buyer_id', $buyer->id)->orderByDesc('w.id')->limit(50)->get();
        $pics = Pictures::all($site);
        $sold = DB::table('ra_phone_order_sales')->whereIn('ra_phone_order_id', $rows->pluck('ra_phone_order_id'))->pluck('ra_phone_order_id')->flip();
        return $rows->map(fn ($o) => ['id' => (int) $o->id, 'ref' => self::ref((int) $o->id), 'at' => \Carbon\Carbon::parse($o->created_at)->timezone('Europe/London')->format('j M Y, H:i'), 'lines' => array_map(fn ($l) => $l + ['pic' => Pictures::find($pics, $l['name'], $l['col'])], json_decode($o->lines, true)), 'n' => (int) $o->quantity, 'ship' => $o->ship, 'cost' => (int) $o->ship_pence, 'total' => $o->goods_pence + $o->ship_pence, 'pay' => $o->pay, 'po' => $o->po,
            'stage' => self::stage($o), 'tracking' => $o->tracking, 'paid' => $o->paid_at !== null, 'invoice' => isset($sold[$o->ra_phone_order_id]), 'cancel' => $o->status === 'open' && $o->stage === 'placed' && !$o->picked && !$o->paid_at])->all();
    }

    public static function stage(object $o): string
    {
        return $o->status === 'cancelled' ? 'cancelled' : ($o->received_at ? 'received' : ($o->stage === 'placed' && $o->picked ? 'packing' : $o->stage));
    }

    private static function own(object $site, object $buyer, int $id): object
    {
        return self::query($site)->where('w.ra_trade_site_buyer_id', $buyer->id)->where('w.id', $id)->first() ?? abort(404);
    }

    public static function received(object $site, object $buyer, int $id): void
    {
        if (self::own($site, $buyer, $id)->stage !== 'sent') PhoneTrade::no('This order has not been sent yet.', 'order');
        DB::table('ra_trade_site_orders')->where('id', $id)->whereNull('received_at')->update(['received_at' => now(), 'updated_at' => now()]);
    }

    /** The shop changes its mind before anyone has started on the order. */
    public static function cancel(object $site, object $buyer, int $id): void
    {
        self::alone($site, function () use ($site, $buyer, $id) {
            $o = self::own($site, $buyer, $id);
            if ($o->status !== 'open' || $o->stage !== 'placed' || $o->picked || $o->paid_at) PhoneTrade::no('We have started on this order. Please call us to change it.', 'order');
            PhoneOrders::state((int) $site->stock_shop_id, [(int) $site->ra_branch_id], self::user($site), (int) $o->ra_phone_order_id, false);
        });
    }

    /** The sales made from this order. @return list<int> */
    public static function sales(object $site, object $buyer, int $id): array
    {
        $s = DB::table('ra_phone_order_sales')->where('ra_phone_order_id', self::own($site, $buyer, $id)->ra_phone_order_id)->orderBy('ra_sale_id')->pluck('ra_sale_id')->map(fn ($v) => (int) $v)->all();
        abort_unless($s, 404, 'The invoice comes when we have packed your order.');
        return $s;
    }

    /** Staff move the order along. */
    public static function step(object $site, int $user, int $id, string $what, ?string $tracking): void
    {
        $o = self::query($site)->where('w.id', $id)->first() ?? abort(404);
        if ($o->status === 'cancelled') PhoneTrade::no('This order was taken off.', 'order');
        $row = match ($what) {
            'packing' => $o->stage === 'placed' ? ['stage' => 'packing'] : PhoneTrade::no('This order is already past that step.', 'order'),
            'sent' => $o->picked ? ['stage' => 'sent', 'sent_at' => $o->sent_at ?? now(), 'tracking' => PhoneTrade::clean($tracking, 120) ?: null] : PhoneTrade::no('Scan the phones and make the sale first.', 'order'),
            'paid' => ['paid_at' => $o->paid_at ?? now()],
            'unpaid' => ['paid_at' => null],
            default => abort(404),
        };
        DB::table('ra_trade_site_orders')->where('id', $id)->update($row + ['updated_at' => now()]);
        PhoneTrade::audit((int) $site->stock_shop_id, $user, 'trade_site.order_'.$what, ['order' => self::ref($id)]);
        if ($what === 'sent') Buyers::tell($site, Buyers::find($site, (int) $o->ra_trade_site_buyer_id), ($o->ship === 'collect' ? 'Ready to collect: ' : 'On its way: ').self::ref($id), $o->ship === 'collect' ? 'Your order is ready to collect.' : 'Your order is on its way.'.($row['tracking'] ? ' Tracking number: '.$row['tracking'].'.' : ''));
    }

    /** The delivery charge for the bulk sale page, once, on the first sale made from the order. @return array{charge: string, charge_name: string, ref: string}|null */
    public static function forSale(int $shop, int $order): ?array
    {
        if (!TradeSite::on()) return null;
        $o = DB::table('ra_trade_site_orders')->where('ra_shop_id', $shop)->where('ra_phone_order_id', $order)->first();
        if (!$o) return null;
        $first = !DB::table('ra_phone_order_sales')->where('ra_phone_order_id', $order)->exists();
        return ['charge' => $first && $o->ship_pence ? number_format($o->ship_pence / 100, 2, '.', '') : '', 'charge_name' => $first && $o->ship_pence ? TradeSite::SHIPS[$o->ship] : '', 'ref' => self::ref((int) $o->id)];
    }
}
