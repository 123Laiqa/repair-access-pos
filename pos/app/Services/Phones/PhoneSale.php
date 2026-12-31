<?php

namespace App\Services\Phones;

use App\Http\Controllers\RaOperationsController;
use App\Services\{RaPriceLists, RaTradeCredit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * A bulk sale with a typed price on every line. This class works out each line's price, discount and VAT choice; the sale itself is
 * recorded by the same code as the till, so stock, IMEIs, money, receipts, returns and reports stay in one place.
 */
final class PhoneSale
{
    /** VAT types offered on a sale: none for a shop that isn't VAT registered. */
    public static function taxes(int $shop, int $branch): array
    {
        $s = DB::table('ra_tax_settings')->where('ra_shop_id', $shop)->first();
        $b = DB::table('ra_branch_tax_settings')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->first();
        if (!$s || !$b || $s->vat_registration_status !== 'registered' || $b->vat_registration_status !== 'registered') return [];
        return array_diff_key(PhoneTrade::TAXES, $s->margin_scheme_enabled && $b->tax_treatment === 'margin_preparation' ? [] : ['margin' => 1]);
    }

    /** Where to pick it from: the branch, and its box and row when those are recorded. */
    public static function spot(string $branch, ?string $box, ?string $row): string
    {
        return implode(', ', array_filter([$branch, trim((string) $box) !== '' ? 'box '.trim($box) : '', trim((string) $row) !== '' ? 'row '.trim($row) : '']));
    }

    /**
     * What was scanned or typed: IMEIs, or a name after ";" for things without one.
     * @return array{rows: list<array>, bad: list<string>, pick: bool}
     */
    public static function find(int $shop, int $branch, string $q, ?int $customer): array
    {
        $list = RaPriceLists::available() ? RaPriceLists::resolve($shop, $customer)['list'] : null;
        if (str_starts_with(ltrim($q), ';')) {
            $q = PhoneTrade::clean(substr(ltrim($q), 1), 80);
            if (mb_strlen($q) < 2) return ['rows' => [], 'bad' => ['Type at least 2 letters after the ; sign.'], 'pick' => true];
            $rows = DB::table('ra_products as p')->join('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_branch_id', $branch))->where('p.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 0)->where('s.quantity', '>', 0);
            if (PhoneRules::shop($shop)['exact'] === 'yes') $rows->where(fn ($x) => $x->where('p.name', $q)->orWhere('p.sku', $q)->orWhere('p.barcode', $q));
            else foreach (preg_split('/\s+/', $q) as $w) $rows->where(fn ($x) => $x->where('p.name', 'like', '%'.addcslashes($w, '%_\\').'%')->orWhere('p.sku', $w)->orWhere('p.barcode', $w));
            $rows = $rows->orderBy('p.name')->limit(20)->get(['p.*', 's.quantity', 's.box_number', 's.row_number']);
            return ['rows' => self::shelf($shop, $branch, $list, $rows), 'bad' => [], 'pick' => true];
        }
        $serials = PhoneStock::serials($q);
        if (count($serials) > ($max = (int) config('ra_phone_trade.max_sell'))) return ['rows' => [], 'bad' => ["Add up to $max IMEIs at a time."], 'pick' => false];
        $units = PhoneStock::dress($shop, PhoneStock::query($shop, [$branch])->addSelect(['p.is_active', 'p.trade_price_pence', 'p.category'])->whereIn('u.serial', $serials)->get())->keyBy(fn ($u) => strtoupper($u->serial));
        $products = $units->map(fn ($u) => (object) ['id' => (int) $u->ra_product_id, 'price_pence' => $u->price_pence, 'trade_price_pence' => $u->trade_price_pence, 'category' => $u->category]);
        $price = $list ? RaPriceLists::prices($shop, $list, $products) : [];
        $web = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('status', 'reserved')->whereIn('serial', $serials)->pluck('serial')->flip();
        $margin = DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->whereNull('ra_sale_line_id')->whereIn('serial', $serials)->where('eligibility_status', 'tax_approved')->pluck('serial')->flip();
        $taxes = self::taxes($shop, $branch);
        $rows = $bad = $unknown = [];
        $trade = PhoneRules::shop($shop)['sale_price'] === 'trade' ? PhoneLevels::trade($shop) : [];
        $known = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serials)->pluck('serial')->map('strtoupper')->flip();
        foreach ($serials as $s) {
            $u = $units->get($s);
            if (!$u && !isset($known[$s]) && preg_match('/^\d{15}$/D', $s)) $unknown[] = $s;
            if (!$u) { $bad[] = "$s is not in stock at this branch."; continue; }
            if ($u->status !== 'in_stock') { $bad[] = "$s is ".($u->status === 'sold' ? 'already sold' : 'not for sale: '.PhoneMoves::name($u->status).($u->hold_note ? ' ('.$u->hold_note.')' : '')).'.'; continue; }
            if (!$u->is_active) { $bad[] = "$s: $u->name is switched off in your products."; continue; }
            if (isset($web[$u->serial])) { $bad[] = "$s is reserved for an online order."; continue; }
            $rows[] = ['s' => $u->serial, 'i' => (int) $u->ra_product_id, 'name' => $u->group, 'detail' => (string) $u->colour, 'p' => isset($trade[$kind = $trade ? PhoneLevels::kind($u) : '']) ? $trade[$kind] : ($u->sale_pence !== null ? (int) $u->sale_pence : (int) ($price[$u->ra_product_id] ?? $u->price_pence)),
                'cost' => $u->cost, 'info' => (string) $u->extra_info, 'at' => self::spot((string) $u->branch, $u->box_number, $u->row_number), 'tax' => isset($taxes['margin'], $margin[$u->serial]) ? 'margin' : 'standard', 'wait' => isset($taxes['margin']) && $u->tax === 'margin' && !isset($margin[$u->serial])];
        }
        return ['rows' => $rows, 'bad' => $bad, 'pick' => false, 'unknown' => $unknown];
    }

    /** Accessories as lines for the sale page. */
    private static function shelf(int $shop, int $branch, mixed $list, \Illuminate\Support\Collection $rows): array
    {
        $price = RaPriceLists::prices($shop, $list, $rows);
        $at = (string) DB::table('ra_branches')->where('id', $branch)->value('name');
        return $rows->map(fn ($p) => ['i' => (int) $p->id, 'name' => $p->name, 'detail' => '', 'max' => (int) $p->quantity, 'p' => $price[$p->id] ?? (int) $p->price_pence, 'cost' => $p->cost_pence === null ? null : (int) $p->cost_pence, 'tax' => 'standard', 'info' => '', 'at' => self::spot($at, $p->box_number, $p->row_number)])->values()->all();
    }

    /** One accessory by its number, ready to go on a sale at this branch. */
    public static function thing(int $shop, int $branch, int $id, ?int $customer): ?array
    {
        $rows = DB::table('ra_products as p')->join('ra_stocks as s', fn ($j) => $j->on('s.ra_product_id', '=', 'p.id')->where('s.ra_branch_id', $branch))->where('p.ra_shop_id', $shop)->where('p.is_active', 1)->where('p.serialized', 0)->where('s.quantity', '>', 0)->where('p.id', $id)->get(['p.*', 's.quantity', 's.box_number', 's.row_number']);
        return self::shelf($shop, $branch, RaPriceLists::available() ? RaPriceLists::resolve($shop, $customer)['list'] : null, $rows)[0] ?? null;
    }

    /** Takes $off from the lines in proportion, to the penny. @param list<int> $totals @return list<int> */
    public static function spread(array $totals, int $off): array
    {
        $sum = array_sum($totals);
        $out = []; $left = $off; $rest = [];
        foreach ($totals as $n => $t) { $cut = intdiv($t * $off, max(1, $sum)); $out[$n] = $t - $cut; $left -= $cut; $rest[$n] = ($t * $off) % max(1, $sum); }
        arsort($rest);
        foreach (array_keys($rest) as $n) { if ($left < 1) break; if ($out[$n] > 0) { $out[$n]--; $left--; } }
        return $out;
    }

    /** Records the sale. Returns its number. Sending the same form twice gives the same sale. */
    public static function save(object $user, int $shop, int $branch, array $d): int
    {
        $done = DB::table('ra_checkout_requests as c')->join('ra_sales as s', 's.id', '=', 'c.ra_sale_id')->where('c.ra_shop_id', $shop)->where('c.token', $d['token'])->where('s.user_id', $user->id)->where('s.ra_branch_id', $branch)->value('s.id');
        return $done ? (int) $done : DB::transaction(fn () => self::record($user, $shop, $branch, ...Currency::sale($shop, $d)));
    }

    /** An earlier day chosen for the sale, kept at the present time of day. Cash and split sales are always today's, because the till counts them now. */
    private static function day(object $user, array $d): ?string
    {
        $on = (string) ($d['sold_on'] ?? '');
        if ($on === '' || $on === now('Europe/London')->format('Y-m-d')) return null;
        if (!PhoneRules::may($user, 'correct')) PhoneTrade::no('Only someone the owner has allowed can date a sale earlier.', 'sold_on');
        if (in_array($d['pay'] ?? '', ['cash', 'split'], true) || !empty($d['use_credit'])) PhoneTrade::no('An earlier date works with card, bank or on account. Money taken now belongs to today.', 'sold_on');
        $t = \Carbon\CarbonImmutable::createFromFormat('Y-m-d H:i:s', $on.' '.now('Europe/London')->format('H:i:s'), 'Europe/London');
        if ($t->isFuture() || $t->lt(now()->subYear())) PhoneTrade::no('Choose a date in the last year.', 'sold_on');
        return $t->utc()->format('Y-m-d H:i:s');
    }

    private static function record(object $user, int $shop, int $branch, array $d, ?array $cur = null): int
    {
        $lines = $d['lines'];
        if (!$lines) PhoneTrade::no('Scan at least one phone.', 'lines');
        $max = (int) config('ra_phone_trade.max_sell');
        if (count($lines) > $max) PhoneTrade::no("One sale can hold up to $max lines.", 'lines');
        $serials = array_values(array_filter(array_map(fn ($l) => (string) ($l['s'] ?? ''), $lines), 'strlen'));
        $units = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->whereIn('serial', $serials)->pluck('ra_product_id', 'serial');
        $taxes = self::taxes($shop, $branch);
        $rows = [];
        foreach ($lines as $l) {
            $s = trim((string) ($l['s'] ?? ''));
            $price = PhoneTrade::pence((string) ($l['p'] ?? ''), 'the price', 'lines');
            if ($price === null) PhoneTrade::no('Type a price for '.($s ?: 'every line').'.', 'lines');
            $id = $s !== '' ? (int) ($units[$s] ?? PhoneTrade::no("$s is not in stock at this branch.", 'lines')) : (int) ($l['i'] ?? 0);
            $tax = $taxes ? ($l['t'] ?? 'standard') : null;
            if ($tax !== null && !isset($taxes[$tax])) PhoneTrade::no('Choose the VAT type for every line.', 'lines');
            $rows[] = ['id' => $id, 's' => $s, 'q' => $s !== '' ? 1 : max(1, min(10000, (int) ($l['q'] ?? 1))), 'u' => $price, 'tax' => $tax];
        }
        $goods = array_sum(array_map(fn ($r) => $r['q'] * $r['u'], $rows));
        $rules = PhoneRules::shop($shop);
        if ($rules['note'] === 'yes' && trim((string) ($d['note'] ?? '')) === '') PhoneTrade::no('This shop needs a note on every bulk sale.', 'note');
        $off = $bps = 0;
        if (($d['discount'] ?? '') !== '' && ($d['discount'] ?? null) !== null) {
            if (($d['discount_type'] ?? 'pounds') === 'percent') {
                if (!preg_match('/^\d{1,2}(\.\d{1,2})?$/D', trim((string) $d['discount']))) PhoneTrade::no('Type a discount from 0 to 99.99%.', 'discount');
                $bps = (int) round((float) $d['discount'] * 100);
                $off = intdiv($goods * $bps + 5000, 10000);
            } else $off = (int) PhoneTrade::pence((string) $d['discount'], 'the discount', 'discount');
        }
        if ($off && $off >= $goods) PhoneTrade::no('The discount must be less than the total.', 'discount');
        $items = $own = [];
        $reverse = 0; $reversed = [];
        foreach ($off ? self::spread(array_map(fn ($r) => $r['q'] * $r['u'], $rows), $off) : array_map(fn ($r) => $r['q'] * $r['u'], $rows) as $n => $total) {
            $r = $rows[$n];
            // Pennies that don't share out equally go on a second row, so every unit price is a whole penny.
            $odd = $total % $r['q'];
            foreach ([[$r['q'] - $odd, intdiv($total, $r['q'])], [$odd, intdiv($total, $r['q']) + 1]] as [$q, $u]) if ($q > 0) {
                $items[] = ['product_id' => $r['id'], 'quantity' => $q, 'serial' => $r['s']];
                $own[] = ['p' => $u, 'tax' => $r['tax']];
            }
            if ($r['tax'] === 'reverse') { $reverse += $total; $reversed[] = $r['s'] ?: (string) $r['id']; }
        }
        if ($rules['below_cost'] === 'no' && $user->ra_role !== 'owner') {
            $cost = $serials ? PhoneStock::dress($shop, PhoneStock::query($shop, [$branch])->whereIn('u.serial', $serials)->get())->pluck('cost', 'serial') : [];
            foreach ($items as $n => $i) if ($i['serial'] !== '' && ($cost[$i['serial']] ?? 0) > $own[$n]['p']) PhoneTrade::no($i['serial'].' would sell below its cost. The owner can do that.', 'lines');
        }
        $charge = (int) PhoneTrade::pence((string) ($d['charge'] ?? ''), 'the extra charge', 'charge');
        $chargeName = $charge ? (PhoneTrade::clean($d['charge_name'] ?? '', 100) ?: 'Extra charge') : null;
        $vatNo = strtoupper(preg_replace('/\s+/', '', (string) ($d['customer_vat'] ?? '')));
        if ($reverse) {
            if (!($d['customer_id'] ?? null) || !preg_match('/^(GB|XI)?(\d{9}|\d{12})$/D', $vatNo)) PhoneTrade::no('Reverse charge needs the customer and their UK VAT number.', 'customer_vat');
            if ($reverse < (int) config('ra_phone_trade.reverse_from_pence')) PhoneTrade::no('Reverse charge is for £5,000 or more of phones before VAT on one invoice. Choose Standard for these lines.', 'lines');
        }
        $total = $goods - $off + $charge;
        if (isset($d['expect']) && (int) $d['expect'] !== $total) PhoneTrade::no('The total is now '.PhoneTrade::money($total).'. Check it and press the button again.', 'expect');
        $customer = (int) ($d['customer_id'] ?? 0) ?: null;
        $soldAt = self::day($user, $d);
        $account = Accounts::forCustomer($shop, $customer);
        $before = $account ? Accounts::balance($shop, $account) : null;
        // What the shop owes them, from phones they brought in or money paid in advance, can go towards this sale.
        $credit = !empty($d['use_credit']) && $before < 0 ? min($total, -$before) : 0;
        if (isset($d['expect_credit']) && (int) $d['expect_credit'] !== $credit) PhoneTrade::no('What you owe them changed to '.PhoneTrade::money($credit).'. Reload the page and check it again.', 'expect');
        $pay = self::payment($shop, $customer, $total, $d, $credit);
        // The bank account the transfer goes into, when one was chosen.
        $bank = ($d['pay'] ?? '') === 'bank' || (($d['pay'] ?? '') === 'split' && trim((string) ($d['bank'] ?? '')) !== '') ? Accounts::on($shop) ? Accounts::bank($shop, 'bank', $d['bank_account_id'] ?? null) : null : null;
        $banked = !$bank ? 0 : (isset($pay['tenders']) ? array_sum(array_map(fn ($t) => $t['method'] === 'bank_transfer_recorded' ? (int) PhoneTrade::pence($t['amount']) : 0, $pay['tenders'])) : $total);
        $internal = Request::create('/internal/phone-sale', 'POST', ['branch_id' => $branch, 'customer_id' => $customer, 'checkout_token' => $d['token'], 'items' => $items] + $pay);
        $internal->setUserResolver(fn () => $user);
        app(RaOperationsController::class)->completePhoneSale($internal, ['lines' => $own, 'sold_at' => $soldAt, 'charge' => $charge, 'charge_name' => $chargeName, 'extras' => [
            'sale_type' => PhoneTrade::clean($d['sale_type'] ?? '', 40) ?: null, 'note' => trim(mb_substr((string) ($d['note'] ?? ''), 0, 1000)) ?: null, 'discount_pence' => $off, 'discount_bps' => $bps ?: null, 'charge_pence' => $charge, 'charge_name' => $chargeName,
            'customer_vat_number' => $reverse ? $vatNo : null, 'reverse_vat_pence' => intdiv($reverse * 20 + 50, 100), 'reverse_serials' => $reversed ? json_encode($reversed) : null]]);
        $sale = (int) DB::table('ra_checkout_requests')->where('ra_shop_id', $shop)->where('token', $d['token'])->value('ra_sale_id');
        if ($credit) self::credit($user, $shop, $branch, $account, $sale, $credit, $d['token']);
        if ($banked) DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->update(['bank_account_id' => $bank, 'bank_pence' => $banked]);
        if ($cur) DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->update($cur);
        // Words changed on this sale only. The shop's usual ones stay as they are.
        if (PhoneReturns::more() && ($own = array_intersect(['bank', 'terms'], (array) ($d['own'] ?? [])))) {
            DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->update(array_combine(array_map(fn ($k) => "own_$k", $own), array_map(fn ($k) => trim((string) ($d["own_$k"] ?? '')), $own)));
            PhoneTrade::audit($shop, (int) $user->id, 'phones.sale_words', ['sale' => $sale, 'changed' => array_values($own)]); // never the bank details themselves
        }
        if (!empty($d['order_id']) && PhoneOrders::on()) PhoneOrders::sold($shop, $branch, (int) $user->id, (int) $d['order_id'], $sale);
        if ($soldAt) PhoneTrade::audit($shop, (int) $user->id, 'phones.sale_dated', ['sale' => $sale, 'date' => $d['sold_on']]);
        if (!empty($d['draft_id']) && PhoneRules::on()) DB::table('ra_phone_drafts')->where('ra_shop_id', $shop)->where('id', $d['draft_id'])->delete();
        // Both balances are kept as they were at the sale, so the invoice never changes later.
        if ($account) DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->whereNull('balance_after_pence')->update(['balance_before_pence' => $before, 'balance_after_pence' => Accounts::balance($shop, $account)]);
        return $sale;
    }

    /** One way of paying, several, or the rest left on the customer's account. */
    public static function payment(int $shop, ?int $customer, int $total, array $d, int $credit = 0): array
    {
        $how = $d['pay'] ?? '';
        $one = ['cash' => 'cash', 'card' => 'card_recorded', 'bank' => 'bank_transfer_recorded'];
        if ($credit && isset($one[$how])) {
            // The rest is paid now, and what they are owed covers the part left open.
            $now = $total - $credit;
            if ($how === 'cash' && ($got = PhoneTrade::pence((string) ($d['cash'] ?? ''), 'the cash', 'cash')) !== null) $now = min($now, $got);
            return ['payment_method' => 'split_recorded', 'tenders' => $now ? [['method' => $one[$how], 'amount' => self::plain($now), 'reference' => null]] : [], 'allow_balance_due' => true];
        }
        if (isset($one[$how])) {
            $got = $how === 'cash' ? PhoneTrade::pence((string) ($d['cash'] ?? ''), 'the cash received', 'cash') : null;
            return ['payment_method' => $one[$how], 'tendered' => $how === 'cash' ? self::plain($got ?? $total) : null];
        }
        $some = $paid = [];
        if ($how === 'split') { foreach ($one as $k => $m) if ($p = PhoneTrade::pence((string) ($d[$k] ?? ''), 'the amount', $k)) { $some[] = ['method' => $m, 'amount' => self::plain($p), 'reference' => null]; $paid[] = $p; } }
        elseif ($how !== 'account') PhoneTrade::no('Choose how it is paid.', 'pay');
        if ($how === 'split' && !$some) PhoneTrade::no('Type at least one amount.', 'cash');
        $left = $total - array_sum($paid);
        if ($left > 0 && !$customer) PhoneTrade::no('Choose the customer first. '.PhoneTrade::money($left).' would be left to pay.', 'customer_id');
        $trade = app(RaTradeCredit::class);
        if (!$some && empty($d['use_credit']) && $trade->enabled($shop) && ($a = $trade->account($shop, $customer)) && $a->enabled) return ['payment_method' => 'on_account'];
        return ['payment_method' => 'split_recorded', 'tenders' => $some, 'allow_balance_due' => $left > 0];
    }

    /**
     * Sets what the shop owes this customer against the sale. Money paid in advance is used first. Phones bought from them are settled by a
     * payment out and the same payment in, so no till or bank total moves.
     */
    private static function credit(object $user, int $shop, int $branch, object $a, int $sale, int $credit, string $token): void
    {
        $left = $credit - min($credit, Accounts::use($user, $shop, (int) $a->id));
        if ($left < 1) return;
        foreach (['out', 'in'] as $way) {
            $h = hash('sha256', "$token|$way");
            Accounts::money($user, $shop, $branch, (int) $a->id, $way, ['amount' => self::plain($left), 'method' => 'bank', 'paid_on' => now('Europe/London')->format('Y-m-d'), 'note' => 'Part exchange, sale #'.$sale,
                'request_key' => substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12)]);
        }
    }

    private static function plain(int $p): string
    {
        return intdiv($p, 100).'.'.str_pad((string) ($p % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function forSale(int $sale): ?object
    {
        return \Illuminate\Support\Facades\Schema::hasTable('ra_sale_extras') ? DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->first() : null;
    }
}
