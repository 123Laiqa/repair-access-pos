<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Trade POS batch 2: an invited shop orders only from the trader who invited it.
 *
 * The trader ticks which lines (parts, accessories, devices) each invited shop may buy and may pick one of
 * its own named price lists for that shop; with no list the trader's trade price is used (retail if none).
 * The buyer sees only those lines of that trader's active products. An order is a request routed to that
 * trader with each line tagged by its line and priced when placed. Nothing else changes: no stock movement,
 * sale, invoice or payment, and the trader's own counter and retail prices are untouched.
 */
final class RaTradeBuying
{
    public const OFFERS = ['part' => 'offer_parts', 'accessory' => 'offer_accessories', 'device' => 'offer_devices'];

    public static function enabled(): bool
    {
        return RaTradeInvites::enabled() && (bool) config('ra_trade_invites.buying') && Schema::hasTable('ra_trade_orders');
    }

    /** Lines the trader lets this shop buy, e.g. ['part', 'accessory']. */
    public static function offered(object $link): array
    {
        return array_keys(array_filter(self::OFFERS, fn ($col) => (bool) ($link->{$col} ?? false)));
    }

    /** What the shop can order from this trader: the trader's offer, less any category another trader alone holds for the shop. */
    public static function available(object $link): array
    {
        return array_values(array_diff(self::offered($link), RaTradeCategoryAccess::blockedFor($link)));
    }

    public function setOffer(int $trader, int $actor, int $shop, array $in): void
    {
        $d = Validator::make($in, ['lines' => 'nullable|array', 'lines.*' => 'in:part,accessory,device', 'price_list_id' => 'nullable|integer|min:1'])->validate();
        $lines = array_values(array_unique($d['lines'] ?? []));
        $listId = $d['price_list_id'] ?? null;
        if ($listId && !RaPriceLists::find($trader, (int) $listId)) {
            throw ValidationException::withMessages(['price_list_id' => 'Choose one of your active price lists.']);
        }
        DB::transaction(function () use ($trader, $actor, $shop, $lines, $listId) {
            $link = DB::table('ra_trade_shop_links')->where('trader_shop_id', $trader)->where('ra_shop_id', $shop)->lockForUpdate()->first();
            abort_unless($link, 404);
            $set = ['price_list_id' => $listId ? (int) $listId : null, 'offer_changed_at' => now(), 'offer_changed_by' => $actor, 'updated_at' => now()];
            foreach (self::OFFERS as $line => $col) $set[$col] = in_array($line, $lines, true);
            DB::table('ra_trade_shop_links')->where('id', $link->id)->update($set);
            $details = ['shop_id' => $shop, 'lines' => $lines, 'price_list_id' => $set['price_list_id']];
            self::audit($actor, $trader, 'trade_shop.offer_changed', $details);
            self::audit($actor, $shop, 'trade_shop.offer_changed', ['trader_shop_id' => $trader] + $details);
        });
    }

    /** The trader's list for this shop, only while it is still an active list of that trader. */
    public static function priceList(object $link): ?object
    {
        return $link->price_list_id ? RaPriceLists::find((int) $link->trader_shop_id, (int) $link->price_list_id) : null;
    }

    /** product id => unit price in pence for this shop. */
    public static function prices(object $link, $products): array
    {
        $list = self::priceList($link);
        if ($list) return RaPriceLists::prices((int) $link->trader_shop_id, $list, $products);
        return collect($products)->keyBy('id')->map(fn ($p) => (int) ($p->trade_price_pence ?? $p->price_pence))->all();
    }

    /** What the shop can order: the trader's active products in the offered lines, with this shop's price. */
    public static function catalogue(object $link, ?string $search = null, ?array $onlyIds = null)
    {
        $offered = self::available($link);
        if (!$offered) return collect();
        $trader = (int) $link->trader_shop_id;
        $q = DB::table('ra_products')->where('ra_shop_id', $trader)->where('is_active', true);
        if ($onlyIds !== null) $q->whereIn('id', $onlyIds ?: [0]);
        if ($search !== null && trim($search) !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($search)).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like));
        }
        $products = $q->orderBy('name')->limit(1000)->get();
        $lines = RaTradeLines::linesFor($trader, $products);
        $products = $products->filter(fn ($p) => in_array($lines[$p->id] ?? null, $offered, true))->values()->take(300);
        if ($products->isEmpty()) return collect();
        $prices = self::prices($link, $products);
        $stock = DB::table('ra_stocks')->where('ra_shop_id', $trader)->whereIn('ra_product_id', $products->pluck('id'))
            ->groupBy('ra_product_id')->selectRaw('ra_product_id, sum(quantity) as qty')->pluck('qty', 'ra_product_id');
        return $products->map(fn ($p) => (object) [
            'id' => (int) $p->id, 'sku' => $p->sku, 'name' => $p->name, 'line' => $lines[$p->id],
            'unit_pence' => (int) $prices[$p->id], 'in_stock' => (int) ($stock[$p->id] ?? 0) > 0,
        ]);
    }

    /** Places an order request with the shop's inviting trader. Retrying with the same key returns the first order. */
    public function place(int $buyer, int $actor, array $in): object
    {
        $d = Validator::make($in, [
            'request_key' => ['required', 'string', 'min:20', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'qty' => 'required|array', 'qty.*' => 'nullable|integer|min:0|max:10000',
            'buyer_note' => 'nullable|string|max:1000', 'trader_shop_id' => 'nullable|integer|min:1',
        ])->validate();
        $qty = array_filter(array_map('intval', $d['qty']), fn ($n) => $n > 0);
        if (!$qty) throw ValidationException::withMessages(['qty' => 'Enter a quantity for at least one item.']);
        if (count($qty) > 100) throw ValidationException::withMessages(['qty' => 'Order up to 100 different items at a time.']);

        return DB::transaction(function () use ($buyer, $actor, $d, $qty) {
            $existing = DB::table('ra_trade_orders')->where('buyer_shop_id', $buyer)->where('request_key', $d['request_key'])->first();
            if ($existing) return $existing;
            // A shop may have several suppliers: the order goes to the one chosen (or the shop's main supplier).
            $link = DB::table('ra_trade_shop_links')->where('ra_shop_id', $buyer)
                ->when($d['trader_shop_id'] ?? null, fn ($q, $t) => $q->where('trader_shop_id', $t), fn ($q) => $q->where('id', RaTradeInvites::link($buyer)?->id ?? 0))
                ->lockForUpdate()->first();
            abort_unless($link, 403);
            if (!RaTradeInvites::isTrader((int) $link->trader_shop_id)) {
                throw ValidationException::withMessages(['qty' => 'Your supplier is not taking trade orders at the moment. No order was sent.']);
            }
            \App\Support\TestCopy::stop($buyer, 'qty');
            RaTradeCommission::assertOpen((int) $link->trader_shop_id);
            if ((RaPrivacyLock::active((int) $link->trader_shop_id)?->trade_mode ?? null) === 'pause') {
                throw ValidationException::withMessages(['qty' => RaShutdown::TRADER_PAUSED.' No order was sent.']);
            }
            $items = self::catalogue($link, null, array_map('intval', array_keys($qty)))->keyBy('id');
            $missing = array_diff(array_map('intval', array_keys($qty)), $items->keys()->all());
            if ($missing) throw ValidationException::withMessages(['qty' => 'Some items are no longer offered to your shop. Refresh the page and try again. No order was sent.']);

            $list = self::priceList($link);
            $total = 0; $rows = [];
            foreach ($qty as $id => $n) {
                $item = $items[(int) $id];
                $lineTotal = $item->unit_pence * $n;
                $total += $lineTotal;
                $rows[] = ['ra_product_id' => $item->id, 'line' => $item->line, 'sku' => $item->sku, 'name' => $item->name,
                    'quantity' => $n, 'unit_price_pence' => $item->unit_pence, 'line_total_pence' => $lineTotal, 'created_at' => now(), 'updated_at' => now()];
            }
            $orderId = DB::table('ra_trade_orders')->insertGetId([
                'trader_shop_id' => $link->trader_shop_id, 'buyer_shop_id' => $buyer, 'placed_by' => $actor, 'request_key' => $d['request_key'],
                'status' => 'requested', 'price_list_name' => $list->name ?? null, 'lines_count' => count($rows), 'total_pence' => $total,
                'buyer_note' => trim((string) ($d['buyer_note'] ?? '')) ?: null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('ra_trade_order_lines')->insert(array_map(fn ($r) => $r + ['trade_order_id' => $orderId], $rows));
            $details = ['order_id' => $orderId, 'lines' => count($rows), 'total_pence' => $total];
            self::audit($actor, $buyer, 'trade_order.placed', $details + ['trader_shop_id' => (int) $link->trader_shop_id]);
            self::audit($actor, (int) $link->trader_shop_id, 'trade_order.received', $details + ['buyer_shop_id' => $buyer]);
            return DB::table('ra_trade_orders')->where('id', $orderId)->first();
        }, 3);
    }

    public function cancel(int $buyer, int $actor, int $id): void
    {
        DB::transaction(function () use ($buyer, $actor, $id) {
            $o = DB::table('ra_trade_orders')->where('id', $id)->where('buyer_shop_id', $buyer)->lockForUpdate()->first();
            abort_unless($o, 404);
            if ($o->status !== 'requested') throw ValidationException::withMessages(['order' => 'Only orders your supplier has not answered yet can be cancelled.']);
            DB::table('ra_trade_orders')->where('id', $id)->update(['status' => 'cancelled', 'cancelled_by' => $actor, 'cancelled_at' => now(), 'updated_at' => now()]);
            self::audit($actor, $buyer, 'trade_order.cancelled', ['order_id' => $id]);
            self::audit($actor, (int) $o->trader_shop_id, 'trade_order.cancelled', ['order_id' => $id, 'buyer_shop_id' => $buyer]);
        });
    }

    public function decide(int $trader, int $actor, int $id, array $in): object
    {
        $d = Validator::make($in, ['decision' => 'required|in:accepted,rejected', 'trader_note' => 'nullable|string|max:1000'])->validate();
        return DB::transaction(function () use ($trader, $actor, $id, $d) {
            $o = DB::table('ra_trade_orders')->where('id', $id)->where('trader_shop_id', $trader)->lockForUpdate()->first();
            abort_unless($o, 404);
            if ($o->status !== 'requested') throw ValidationException::withMessages(['order' => 'This order was already answered or cancelled.']);
            DB::table('ra_trade_orders')->where('id', $id)->update(['status' => $d['decision'], 'trader_note' => trim((string) ($d['trader_note'] ?? '')) ?: null,
                'decided_by' => $actor, 'decided_at' => now(), 'updated_at' => now()]);
            self::audit($actor, $trader, 'trade_order.'.$d['decision'], ['order_id' => $id, 'buyer_shop_id' => (int) $o->buyer_shop_id]);
            self::audit($actor, (int) $o->buyer_shop_id, 'trade_order.'.$d['decision'], ['order_id' => $id, 'trader_shop_id' => $trader]);
            $fresh = DB::table('ra_trade_orders')->where('id', $id)->first();
            RaTradeCommission::accrue($fresh);
            return $fresh;
        });
    }

    public const STATUSES = ['requested' => 'Waiting', 'accepted' => 'Accepted', 'rejected' => 'Declined', 'cancelled' => 'Cancelled'];

    /** The shared reference both sides see, e.g. #42. */
    public static function ref(int $id): string
    {
        return '#'.$id;
    }

    /** Valid filters from a request: ref (#42 or 42), status, from, to (Y-m-d). */
    public static function filters(array $in): array
    {
        $f = ['ref' => null, 'status' => null, 'from' => null, 'to' => null];
        $ref = ltrim(trim((string) ($in['ref'] ?? '')), '#');
        if ($ref !== '' && ctype_digit($ref) && strlen($ref) <= 12) $f['ref'] = (int) $ref;
        elseif ($ref !== '') $f['ref'] = -1;   // not a reference: matches nothing
        if (isset(self::STATUSES[$in['status'] ?? ''])) $f['status'] = $in['status'];
        foreach (['from', 'to'] as $k) {
            $v = (string) ($in[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false) $f[$k] = $v;
        }
        return $f;
    }

    /**
     * Full order history for one side, newest first, paginated. $side is 'buyer_shop_id' (orders sent)
     * or 'trader_shop_id' (orders received). Each order carries its lines and a dated timeline.
     */
    public static function history(string $side, int $shop, array $filters = [], int $perPage = 25, string $pageName = 'page')
    {
        abort_unless(in_array($side, ['buyer_shop_id', 'trader_shop_id'], true), 500);
        $f = $filters + ['ref' => null, 'status' => null, 'from' => null, 'to' => null];
        $q = DB::table('ra_trade_orders as o')->join('ra_shops as b', 'b.id', '=', 'o.buyer_shop_id')->join('ra_shops as t', 't.id', '=', 'o.trader_shop_id')
            ->where('o.'.$side, $shop)->select(['o.*', 'b.name as buyer_name', 't.name as trader_name']);
        if ($f['ref'] !== null) $q->where('o.id', $f['ref']);
        if ($f['status']) $q->where('o.status', $f['status']);
        if ($f['from']) $q->where('o.created_at', '>=', $f['from'].' 00:00:00');
        if ($f['to']) $q->where('o.created_at', '<=', $f['to'].' 23:59:59');
        $page = $q->orderByDesc('o.created_at')->orderByDesc('o.id')->paginate($perPage, ['*'], $pageName)->withQueryString();
        $lines = DB::table('ra_trade_order_lines')->whereIn('trade_order_id', $page->pluck('id')->all() ?: [0])->orderBy('id')->get()->groupBy('trade_order_id');
        $page->getCollection()->transform(function ($o) use ($lines) {
            $o->lines = $lines->get($o->id, collect());
            $o->timeline = self::timeline($o);
            return $o;
        });
        return $page;
    }

    /** Dated events both sides may see: submitted (with the buyer's note), answered (with the trader's note), cancelled. */
    public static function timeline(object $o): array
    {
        $t = [['at' => $o->created_at, 'what' => 'Sent to '.$o->trader_name, 'note' => $o->buyer_note]];
        if ($o->decided_at) $t[] = ['at' => $o->decided_at, 'what' => ($o->status === 'accepted' ? 'Accepted' : 'Declined').' by '.$o->trader_name, 'note' => $o->trader_note];
        if ($o->cancelled_at) $t[] = ['at' => $o->cancelled_at, 'what' => 'Cancelled by '.$o->buyer_name, 'note' => null];
        return $t;
    }

    public static function waiting(int $trader): int
    {
        return DB::table('ra_trade_orders')->where('trader_shop_id', $trader)->where('status', 'requested')->count();
    }

    private static function audit(?int $actor, int $shop, string $action, array $details): void
    {
        DB::table('ra_audit_logs')->insert(['actor_id' => $actor, 'ra_shop_id' => $shop, 'action' => $action,
            'details' => json_encode($details), 'created_at' => now(), 'updated_at' => now()]);
    }
}
