<?php

namespace App\Services\Phones;

use Illuminate\Support\Facades\DB;

/** Bulk sales that are not finished yet. They keep what was scanned and typed; stock and prices are looked up again when one is opened. */
final class PhoneDrafts
{
    public const KEEP = 90; // days

    public static function save(int $shop, int $branch, int $user, ?int $id, ?int $customer, array $data): ?int
    {
        $data = array_intersect_key($data, array_flip(['sale_type', 'note', 'sold_on', 'lines', 'discount', 'discount_type', 'charge', 'charge_name', 'currency', 'rate', 'order_id', 'own', 'own_bank', 'own_terms']));
        $cur = ($data['currency'] ?? '') && preg_match('/^\d{1,5}(\.\d{1,6})?$/D', (string) ($data['rate'] ?? '')) && (float) $data['rate'] > 0 ? [$data['currency'], (int) round((float) $data['rate'] * 1000000)] : null;
        $data['lines'] = array_map(fn ($l) => ['s' => (string) ($l['s'] ?? ''), 'i' => (int) ($l['i'] ?? 0), 'n' => PhoneTrade::clean($l['n'] ?? '', 180), 'q' => max(1, (int) ($l['q'] ?? 1)), 'p' => (string) ($l['p'] ?? ''), 't' => $l['t'] ?? null], array_values($data['lines'] ?? []));
        if ($customer && !DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) $customer = null;
        $row = ['ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'user_id' => $user, 'data' => json_encode($data), 'items' => array_sum(array_column($data['lines'], 'q')),
            'pence' => array_sum(array_map(fn ($l) => preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $l['p']) ? Currency::pence((int) round((float) $l['p'] * 100), $cur) * $l['q'] : 0, $data['lines'])), 'updated_at' => now()];
        DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->where('updated_at', '<', now()->subDays(self::KEEP))->delete();
        $mine = $id ? DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->where('id', $id) : null;
        if ($mine && $mine->exists()) {
            if (!$data['lines']) { $mine->delete(); return null; }
            $mine->update($row);
            return $id;
        }
        // Not found means it was finished or thrown away on another screen, so it isn't brought back.
        if ($id || !$data['lines']) return null;
        return (int) DB::table('ra_phone_drafts')->insertGetId($row + ['ra_shop_id' => $shop, 'created_at' => now()]);
    }

    public static function all(int $shop, array $branches)
    {
        return DB::table('ra_phone_drafts as d')->leftJoin('ra_customers as c', 'c.id', '=', 'd.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'd.user_id')->where('d.ra_shop_id', $shop)->whereIn('d.ra_branch_id', $branches)
            ->orderByDesc('d.updated_at')->limit(200)->get(['d.id', 'd.ra_branch_id', 'd.items', 'd.pence', 'd.updated_at', 'd.corrects_sale_id', 'c.name as customer', 'u.name as person']);
    }

    /** The draft as the sale page needs it: phones that can't be sold any more are left off and named. */
    public static function open(int $shop, array $branches, int $id): array
    {
        $d = DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $id)->first() ?? abort(404);
        $x = json_decode($d->data, true);
        $by = array_column(array_filter($x['lines'], fn ($l) => $l['s'] !== ''), null, 's');
        $rows = $bad = [];
        foreach (array_chunk(array_keys($by), (int) config('ra_phone_trade.max_sell')) as $some) {
            $f = PhoneSale::find($shop, (int) $d->ra_branch_id, implode(' ', $some), (int) $d->ra_customer_id ?: null);
            foreach ($f['rows'] as $r) $rows[] = ['p' => self::price($by[$r['s']]['p']), 'q' => 1, 'tax' => $by[$r['s']]['t'] ?? $r['tax'], 'typed' => true] + $r;
            array_push($bad, ...$f['bad']);
        }
        foreach ($x['lines'] as $l) if ($l['s'] === '') {
            $p = DB::table('ra_products as p')->join('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_branch_id', $d->ra_branch_id))->where('p.ra_shop_id', $shop)->where('p.id', $l['i'])->where('p.is_active', 1)->where('p.serialized', 0)->where('s.quantity', '>', 0)->first(['p.id', 'p.name', 'p.cost_pence', 's.quantity', 's.box_number', 's.row_number']);
            if (!$p) { $bad[] = ($l['n'] ?: 'One item').' is not in stock now.'; continue; }
            if ($p->quantity < $l['q']) $bad[] = "Only $p->quantity of $p->name left.";
            $rows[] = ['i' => (int) $p->id, 'name' => $p->name, 'detail' => '', 'max' => (int) $p->quantity, 'p' => self::price($l['p']), 'q' => min($l['q'], (int) $p->quantity), 'cost' => $p->cost_pence === null ? null : (int) $p->cost_pence, 'tax' => $l['t'] ?? 'standard', 'info' => '', 'at' => PhoneSale::spot($at ??= (string) DB::table('ra_branches')->where('id', $d->ra_branch_id)->value('name'), $p->box_number, $p->row_number), 'typed' => true];
        }
        return ['id' => (int) $d->id, 'branch' => (int) $d->ra_branch_id, 'customer' => (int) $d->ra_customer_id ?: null, 'corrects' => $d->corrects_sale_id, 'lines' => $rows, 'bad' => $bad, 'updated_at' => $d->updated_at] + array_diff_key($x, ['lines' => 1]);
    }

    private static function price(string $p): ?int
    {
        return preg_match('/^\d{1,7}(\.\d{1,2})?$/D', $p) ? (int) round((float) $p * 100) : null;
    }

    /**
     * Correcting a finished sale: its phones come back and a draft opens with the same phones, prices and customer. The first invoice and its
     * return stay on record, because a finished invoice is never rewritten.
     */
    public static function correct(object $user, int $shop, array $branches, int $sale, array $d): int
    {
        return DB::transaction(function () use ($user, $shop, $branches, $sale, $d) {
            $s = DB::table('ra_sales')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('id', $sale)->lockForUpdate()->first() ?? abort(404);
            $lines = self::phones($shop, $sale);
            $old = DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->where('corrects_sale_id', $sale)->value('id');
            if ($lines->isEmpty() && $old) return (int) $old; // pressed twice
            if ($lines->isEmpty()) PhoneTrade::no('None of the phones on this sale can be taken back now.', 'sale');
            $total = (int) $lines->sum('line_pence');
            $return = PhoneReturns::takeBack($user, $shop, $branches, $lines->pluck('serial')->all(), ['place' => 'in_stock', 'category' => 'other', 'reason' => 'Sale #'.$sale.' corrected: '.PhoneTrade::clean($d['reason'], 200), 'money' => $d['money'], 'expect' => $total, 'request_key' => $d['request_key']]);
            $x = PhoneSale::forSale($sale);
            $id = self::save($shop, (int) $s->ra_branch_id, (int) $user->id, null, (int) $s->ra_customer_id ?: null, ['sale_type' => $x->sale_type ?? null, 'note' => trim(($x->note ?? '')), 'sold_on' => null,
                'lines' => $lines->map(fn ($l) => ['s' => $l->serial, 'i' => $l->ra_product_id, 'n' => $l->product_name, 'q' => 1, 'p' => sprintf('%d.%02d', intdiv((int) $l->line_pence, 100), $l->line_pence % 100), 't' => null])->all()]);
            DB::table('ra_phone_drafts')->where('id', $id)->update(['corrects_sale_id' => $sale]);
            PhoneTrade::audit($shop, (int) $user->id, 'phones.sale_corrected', ['sale' => $sale, 'return' => $return->id, 'draft' => $id]);
            return $id;
        }, 3);
    }

    /** Phones that are still out on this sale. */
    public static function phones(int $shop, int $sale)
    {
        return DB::table('ra_sale_lines as l')->join('ra_serial_units as u', 'u.id', '=', 'l.ra_serial_unit_id')->where('u.ra_shop_id', $shop)->where('l.ra_sale_id', $sale)->where('u.status', 'sold')->where('u.ra_sale_id', $sale)->orderBy('l.id')->get(['u.serial', 'l.ra_product_id', 'l.product_name', 'l.line_pence']);
    }
}
