<?php

namespace App\Services\Phones;

use App\Http\Controllers\{RaFinancialController, RaReturnsController};
use App\Services\RaRetailTenderService;
use App\Support\RaRetailCashLedger;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Schema};
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A whole box of IMEIs back from a customer, or back to a supplier. Customer returns go through the same steps as the Returns page
 * (ask, check, approve, refund), so credit notes, VAT, the till and reports stay right; this only does them for many sales at once.
 */
final class PhoneReturns
{
    public const MONEY = ['account' => 'Keep it on their account', 'cash' => 'Cash', 'card' => 'Card', 'bank' => 'Bank transfer', 'split' => 'Split between them'];
    public const PLACES = ['in_stock' => 'Stock, checked and fine to sell', 'qc' => 'QC, to be checked first', 'unprocessed' => 'Unprocessed, to be sorted later'];
    private const TENDER = ['cash' => 'cash', 'card' => 'card_recorded', 'bank' => 'bank_transfer_recorded'];
    private const PAID = ['cash', 'card_recorded', 'bank_transfer_recorded', 'split_recorded'];

    /** Accessories, a price for each phone, another currency, and words for one sale: the newest update has been put on. */
    public static function more(): bool
    {
        return Schema::hasTable('ra_phone_return_items');
    }

    /** @return array{rows: list<object>, bad: array<string, string>, pence: int} */
    public static function fromCustomer(int $shop, array $branches, array $serials): array
    {
        if (!$serials) PhoneTrade::no('Scan or type at least one IMEI.', 'imeis');
        if (count($serials) > ($max = (int) config('ra_phone_trade.max_costs'))) PhoneTrade::no("Do up to $max phones at a time. This list has ".count($serials).'.', 'imeis');
        $found = DB::table('ra_serial_units as u')->leftJoin('ra_sales as s', 's.id', '=', 'u.ra_sale_id')->leftJoin('ra_sale_lines as l', fn ($j) => $j->on('l.ra_sale_id', '=', 's.id')->on('l.ra_serial_unit_id', '=', 'u.id'))->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')
            ->where('u.ra_shop_id', $shop)->whereIn('u.serial', $serials)->get(['u.id', 'u.serial', 'u.status', 'u.ra_shop_id', 'u.ra_branch_id', 'u.ra_product_id', 's.id as sale', 's.status as sale_status', 's.ra_branch_id as sale_branch', 's.payment_method', 's.ra_customer_id', 's.created_at as sold_at', 'l.id as line', 'l.line_pence', 'l.product_name', 'c.name as customer'])->keyBy('serial');
        $back = DB::table('ra_sale_return_lines as l')->join('ra_sale_returns as r', 'r.id', '=', 'l.ra_sale_return_id')->whereIn('l.ra_sale_line_id', $found->pluck('line')->filter()->all())->whereIn('r.status', ['pending', 'approved', 'completed'])->pluck('l.ra_sale_line_id')->flip();
        $rows = []; $bad = [];
        foreach ($serials as $s) {
            $u = $found->get($s);
            $why = match (true) {
                !$u => 'You never had this IMEI.',
                in_array($u->status, PhoneMoves::owned(), true) => 'It is still in your stock.',
                $u->status !== 'sold' || !$u->line || $u->sale_status !== 'completed' => 'It is not on a finished sale.',
                !in_array((int) $u->sale_branch, $branches, true) => 'It was sold at a branch you don\'t work at.',
                isset($back[$u->line]) => "It already has a return on sale #$u->sale.",
                !in_array($u->payment_method, self::PAID, true) => "Sale #$u->sale was paid another way. Use the Returns page for it.",
                default => null,
            };
            if ($why) $bad[$s] = $why; else $rows[] = $u;
        }
        return ['rows' => $rows, 'bad' => $bad, 'pence' => array_sum(array_map(fn ($u) => (int) $u->line_pence, $rows))];
    }

    /**
     * Accessories still out on these sales, with what is left of each line and of its price.
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function accessories(int $shop, array $branches, array $sales, ?int $customer = null): \Illuminate\Support\Collection
    {
        if (!self::more() || (!$sales && !$customer)) return collect();
        $lines = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->join('ra_products as p', 'p.id', '=', 'l.ra_product_id')->leftJoin('ra_customers as c', 'c.id', '=', 's.ra_customer_id')
            ->where('s.ra_shop_id', $shop)->whereIn('s.ra_branch_id', $branches)->where('s.status', 'completed')->whereIn('s.payment_method', self::PAID)->whereNull('l.ra_serial_unit_id')->where('p.serialized', 0)->where('p.sku', 'not like', 'RA-%')
            ->where(fn ($q) => $q->whereIn('s.id', $sales ?: [0])->when($customer, fn ($w) => $w->orWhere('s.ra_customer_id', $customer)))
            ->orderByDesc('s.id')->orderBy('l.id')->limit(200)->get(['l.id as line', 'l.quantity', 'l.line_pence', 'l.product_name as name', 'l.ra_product_id', 's.id as sale', 's.ra_branch_id as sale_branch', 's.ra_customer_id', 's.created_at as sold_at', 'c.name as customer']);
        $gone = DB::table('ra_sale_return_lines as l')->join('ra_sale_returns as r', 'r.id', '=', 'l.ra_sale_return_id')->whereIn('l.ra_sale_line_id', $lines->pluck('line'))->whereIn('r.status', ['pending', 'approved', 'completed'])->groupBy('l.ra_sale_line_id')->selectRaw('l.ra_sale_line_id as line, SUM(l.quantity) as q, SUM(l.amount_pence) as p')->get()->keyBy('line');
        return $lines->each(function ($l) use ($gone) {
            $l->left = (int) $l->quantity - (int) ($gone[$l->line]->q ?? 0);
            $l->worth = (int) $l->line_pence - (int) ($gone[$l->line]->p ?? 0);
            $l->each = $l->left > 0 ? intdiv($l->worth, $l->left) : 0;
        })->filter(fn ($l) => $l->left > 0)->values();
    }

    /** What this many of a line are worth, to the penny, worked out the way the Returns page does it. */
    private static function worth(object $l, int $q): int
    {
        return intdiv($l->worth * $q, $l->left);
    }

    /** The saved return for this form, if it was sent before. */
    private static function before(int $shop, string $key, string $hash): ?object
    {
        DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
        $was = DB::table('ra_phone_returns')->where('ra_shop_id', $shop)->where('request_key', $key)->first();
        if ($was && !hash_equals($was->request_hash, $hash)) PhoneTrade::no('This form was already used for a different list. Start again.', 'imeis');
        return $was;
    }

    /**
     * $d: place, money, cash, card and bank (pence, for a split), keep (pence held back), reason, category, expect, request_key.
     * With the newest update also: given (IMEI => pence given back), items (sale line => how many), item_each (sale line => pence given for each),
     * item_place (in_stock or damaged), on (an earlier date for the paper), cur (currency and rate)
     */
    public static function takeBack(object $user, int $shop, array $branches, array $serials, array $d): object
    {
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Recording money is switched off for this POS.');
        $reason = PhoneTrade::clean($d['reason'], 300);
        $keep = (int) ($d['keep'] ?? 0);
        $split = $d['money'] === 'split' ? array_map(fn ($k) => (int) ($d[$k] ?? 0), array_combine(array_keys(self::TENDER), array_keys(self::TENDER))) : [];
        if (($keep || $split) && !Accounts::more()) PhoneTrade::no('This needs the newest update of the POS first.', 'money');
        $said = $reason === '' ? 'No reason given' : (mb_strlen($reason) < 5 ? 'Reason: '.$reason : $reason);
        $given = array_filter($d['given'] ?? [], fn ($p) => $p !== null);
        $items = array_filter(array_map('intval', $d['items'] ?? []));
        $today = now('Europe/London')->toDateString();
        $on = ($d['on'] ?? '') ?: $today;
        $extra = $given || $items || $on !== $today || !empty($d['cur']);
        if ($extra && !self::more()) PhoneTrade::no('This needs the newest update of the POS first.', 'imeis');
        if ($on !== $today && !PhoneRules::may($user, 'correct')) PhoneTrade::no('Only someone the owner has allowed can date a return earlier.', 'on');
        $hash = hash('sha256', json_encode(array_merge(['customer', $serials, $d['place'], $d['money'], $d['category'], $reason], $keep || $split ? [$keep, $split] : [], $extra ? ['more', $given, $items, $d['item_each'] ?? [], $d['item_place'] ?? '', $on, $d['cur'] ?? null] : [])));
        try {
            return DB::transaction(function () use ($user, $shop, $branches, $serials, $d, $reason, $said, $hash, $keep, $split, $given, $items, $on, $today) {
                if ($was = self::before($shop, $d['request_key'], $hash)) return $was;
                $list = $serials || !$items ? self::fromCustomer($shop, $branches, $serials) : ['rows' => [], 'bad' => [], 'pence' => 0];
                if ($list['bad']) PhoneTrade::no(array_key_first($list['bad']).': '.reset($list['bad']).' Take it off the list. Nothing was returned.', 'imeis');
                if ((int) $d['expect'] !== $list['pence']) PhoneTrade::no('The total is now '.PhoneTrade::money($list['pence']).'. Check it and press the button again.', 'imeis');
                $things = [];
                if ($items) {
                    $out = self::accessories($shop, $branches, DB::table('ra_sale_lines')->whereIn('id', array_keys($items))->pluck('ra_sale_id')->unique()->all())->keyBy('line');
                    foreach ($items as $line => $q) {
                        $l = $out[$line] ?? PhoneTrade::no('One of the accessories is no longer out on that sale. Check the list again. Nothing was returned.', 'items');
                        if ($q < 0 || $q > $l->left) PhoneTrade::no("Only $l->left of $l->name can come back from sale #$l->sale. Nothing was returned.", 'items');
                        $l->take = $q; $l->pence = self::worth($l, $q);
                        $each = $d['item_each'][$line] ?? null;
                        $l->given = $each === null ? $l->pence : min($l->pence, $each * $q);
                        if ($each !== null && $each > $l->each + 1) PhoneTrade::no("They paid ".PhoneTrade::money($l->each)." for each $l->name, so you can't give back more than that.", 'items');
                        $keep += $l->pence - $l->given; $things[] = $l;
                    }
                }
                foreach ($list['rows'] as $u) {
                    $u->given = $given[$u->serial] ?? (int) $u->line_pence;
                    if ($u->given > (int) $u->line_pence) PhoneTrade::no("They paid ".PhoneTrade::money((int) $u->line_pence)." for $u->serial, so you can't give back more than that.", 'given');
                    $keep += (int) $u->line_pence - $u->given;
                }
                $all = array_merge($list['rows'], $things);
                if ($on > $today) PhoneTrade::no('The date can\'t be in the future.', 'on');
                if ($on !== $today && ($s = collect($all)->first(fn ($x) => \Carbon\CarbonImmutable::parse($x->sold_at, 'UTC')->setTimezone('Europe/London')->toDateString() > $on))) PhoneTrade::no("Sale #$s->sale was made after that date.", 'on');
                $total = $list['pence'] + array_sum(array_column($things, 'pence'));
                $people = array_values(array_unique(array_map(fn ($u) => (int) $u->ra_customer_id, $all)));
                if ($d['money'] === 'account' && in_array(0, $people, true)) PhoneTrade::no('Some of these were sold without a customer name, so there is no account to put the money on. Choose cash, card or bank transfer.', 'money');
                if ($d['swap'] ?? false) { if (count($people) > 1 || !$people[0]) PhoneTrade::no('A swap needs everything to be from one named customer.', 'swap'); if ($d['money'] !== 'account') PhoneTrade::no('For a swap the money stays on their account until the new sale.', 'money'); }
                if ($keep && (count($people) > 1 || !$people[0] || !Accounts::forCustomer($shop, $people[0]))) PhoneTrade::no('To give back less than they paid, everything must be from one named customer.', 'keep');
                $id = DB::table('ra_phone_returns')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $all[0]->sale_branch, 'kind' => 'customer', 'ra_customer_id' => count($people) === 1 ? ($people[0] ?: null) : null, 'returned_on' => $on,
                    'reason' => $reason ?: null, 'money' => $d['money'], 'unit_count' => count($list['rows']), 'pence' => $total, 'request_key' => $d['request_key'], 'request_hash' => $hash, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]
                    + (self::more() ? ['other_count' => $things ? array_sum(array_column($things, 'take')) : null] + (empty($d['cur']) ? [] : ['currency' => $d['cur'][0], 'rate_micro' => $d['cur'][1], 'currency_minor' => intdiv(($total - $keep) * $d['cur'][1] + 500000, 1000000)]) : []));
                foreach (collect($all)->groupBy('sale') as $sale => $units) foreach ($units->chunk(50) as $some) if ($job = self::oneSale($user, $shop, $id, (int) $sale, $some->values()->all(), $d, $said)) $jobs[] = $job;
                $paid = self::settle($user, $shop, $id, $jobs ?? [], $d['money'], $split, $keep, (int) $people[0], $total);
                if ($keep || $split) DB::table('ra_phone_returns')->where('id', $id)->update(['kept_pence' => $keep ?: null] + ($split ? ['cash_pence' => $paid['cash'], 'card_pence' => $paid['card'], 'bank_pence' => $paid['bank']] : []));
                if ($d['money'] === 'account') foreach (array_filter($people) as $c) if ($a = Accounts::forCustomer($shop, $c)) Accounts::use($user, $shop, (int) $a->id);
                PhoneTrade::audit($shop, (int) $user->id, 'phones.customer_return', ['return' => $id, 'phones' => count($list['rows']), 'accessories' => count($things), 'pence' => $total, 'place' => $d['place'], 'money' => $d['money'], 'kept' => $keep, 'date' => $on]);
                return DB::table('ra_phone_returns')->where('id', $id)->first();
            }, 3);
        } catch (HttpException $e) {
            if ($e->getStatusCode() >= 500 || $e->getMessage() === '') throw $e;
            PhoneTrade::no($e->getMessage().' Nothing was returned.', 'imeis');
        }
    }

    private static function oneSale(object $user, int $shop, int $id, int $sale, array $units, array $d, string $reason): ?array
    {
        $ask = fn (array $in) => self::asked($user, $in);
        $data = fn (JsonResponse $j) => $j->getData(true);
        $returns = app(RaReturnsController::class); $money = app(RaFinancialController::class);
        $return = (int) $data($returns->store($ask(['sale_id' => $sale, 'reason' => $reason, 'reason_category' => $d['category'], 'receipt_verified' => true, 'items' => array_map(fn ($u) => ['sale_line_id' => $u->line, 'quantity' => $u->take ?? 1], $units)])))['return_id'];
        $lines = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return)->get()->keyBy('ra_sale_line_id');
        $stock = $d['place'] === 'in_stock'; $to = PhoneMoves::name($d['place']);
        $broken = ($d['item_place'] ?? '') === 'damaged';
        foreach ($units as $u) {
            $fine = isset($u->take) ? !$broken : $stock;
            $returns->inspectCondition($ask(['condition' => $fine ? 'good' : 'faulty', 'notes' => $fine ? null : 'Goes to '.(isset($u->take) ? 'damaged stock' : $to)]), (int) $lines[$u->line]->id);
        }
        $returns->approve($ask(['condition_verified' => true, 'exception_reason' => 'Bulk return '.$id.': '.$reason]), $return);
        foreach ($units as $u) {
            $l = $lines[$u->line];
            if (isset($u->take)) {
                // An accessory: how many came back, to stock or to the damaged stock list.
                if ((int) $l->amount_pence !== $u->pence) PhoneTrade::no("$u->name changed while you were working. Check the list again.", 'items');
                $money->inspectReturnLine($ask(['disposition' => $broken ? 'quarantine' : 'restock', 'condition' => $broken ? 'faulty' : 'good', 'notes' => 'Bulk return '.$id]), (int) $l->id);
                DB::table('ra_phone_return_items')->insert(['ra_shop_id' => $shop, 'ra_phone_return_id' => $id, 'ra_product_id' => $u->ra_product_id, 'name' => mb_substr($u->name, 0, 180), 'quantity' => $u->take, 'pence' => $u->pence, 'given_pence' => $u->given < $u->pence ? $u->given : null, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $return, 'place' => $broken ? 'damaged' : 'in_stock', 'created_at' => now(), 'updated_at' => now()]);
                continue;
            }
            if ($stock) {
                $money->inspectReturnLine($ask(['disposition' => 'restock', 'condition' => 'good', 'notes' => 'Bulk return '.$id]), (int) $l->id);
            } else {
                // Back with the shop but not for sale: it waits there until someone moves it.
                $now = DB::table('ra_serial_units')->where('id', $u->id)->lockForUpdate()->first();
                if ($now->status !== 'sold' || (int) $now->ra_sale_id !== $sale) PhoneTrade::no("$u->serial changed while you were working. Check the list again.", 'imeis');
                DB::table('ra_serial_units')->where('id', $u->id)->update(['status' => $d['place'], 'ra_sale_id' => null, 'updated_at' => now()]);
                DB::table('ra_return_inspections')->insert(['ra_shop_id' => $shop, 'ra_sale_return_line_id' => $l->id, 'inspected_by' => $user->id, 'disposition' => 'quarantine', 'condition' => 'faulty', 'notes' => 'In '.$to.', bulk return '.$id, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_sale_return_lines')->where('id', $l->id)->update(['restock' => false, 'condition' => 'faulty', 'updated_at' => now()]);
            }
            PhoneStock::detail($shop, (int) $u->id);
            DB::table('ra_unit_details')->where('ra_serial_unit_id', $u->id)->update(['placed_at' => now(), 'technician_id' => null, 'hold_note' => null, 'updated_at' => now()] + (PhoneNames::on() ? ['spot' => null] : []));
            PhoneTrade::event($shop, (int) $u->id, (int) $user->id, 'move', 'Customer', $to, "Return $id, sale #$sale");
            DB::table('ra_phone_return_units')->insert(['ra_phone_return_id' => $id, 'ra_serial_unit_id' => $u->id, 'ra_sale_id' => $sale, 'ra_sale_return_id' => $return, 'pence' => (int) $l->amount_pence, 'place' => $d['place']] + (self::more() && $u->given < (int) $l->amount_pence ? ['given_pence' => $u->given] : []));
        }
        // On a sale with money still to pay, the goods credit comes off that first. Only what is due back is refunded.
        $total = (int) $lines->sum('amount_pence');
        $account = app(RaRetailTenderService::class)->current($shop, $sale, true);
        $due = $account ? min($total, (int) $account['available_refund_pence']) : $total;
        return $due < 1 ? null : ['return' => $return, 'sale' => $sale, 'due' => $due, 'branch' => (int) $units[0]->sale_branch, 'customer' => (int) $units[0]->ra_customer_id];
    }

    /** Gives the money back, one or more refunds for each sale. What is kept back comes in again the same way it went out, so the till and the books agree. */
    private static function settle(object $user, int $shop, int $id, array $jobs, string $way, array $split, int $keep, int $customer, int $total): array
    {
        $due = array_sum(array_column($jobs, 'due'));
        // On an account nothing is handed over, so what is kept back can also be more than is due now: they simply owe it.
        if ($keep > ($way === 'account' ? $total : $due)) PhoneTrade::no($due ? 'Only '.PhoneTrade::money($due).' is due back, so you can\'t keep more than that.' : 'No money is due back on these, so there is nothing to keep.', 'keep');
        if ($split && array_sum($split) !== $due - $keep) PhoneTrade::no(PhoneTrade::money($due - $keep).' is due back. Make cash, card and bank come to that.', 'money');
        $left = $split ?: (isset(self::TENDER[$way]) ? [$way => $due - $keep] : []);
        $kept = null;
        if ($keep && $left) { $kept = array_search(max($left), $left, true); $left[$kept] += $keep; }
        foreach ($jobs as $j) {
            $parts = $way === 'account' ? [self::paidBy($j['sale']) => $j['due']] : [];
            if ($way !== 'account') for ($n = $j['due']; $n > 0;) {
                $m = array_key_first(array_filter($left)) ?? throw new \LogicException('Return money does not add up.');
                $n -= $parts[$m] = min($n, $left[$m]); $left[$m] -= $parts[$m];
            }
            foreach ($parts as $m => $p) {
                self::refund($user, $id, $j['return'], $m, $p, $way === 'account');
                // The refund and this payment in advance cancel out in the till and in the bank; what stays is the customer's credit.
                if ($way === 'account') self::keep($user, $shop, $j['branch'], $j['customer'], $m, $p, "Kept from return $id, sale #{$j['sale']}", $id);
            }
        }
        if ($keep) {
            $a = Accounts::forCustomer($shop, $customer);
            if ($kept) self::keep($user, $shop, $jobs[0]['branch'], $jobs[0]['customer'], $kept, $keep, "Kept back on return $id", $id);
            Accounts::entry((int) $user->id, $shop, (int) $a->id, 'credit', $keep, ['entry_on' => now('Europe/London')->toDateString(), 'note' => "Kept back on return $id", 'request_key' => (string) \Illuminate\Support\Str::uuid()]);
        }
        return $split;
    }

    private static function asked(object $user, array $in): Request
    {
        $r = Request::create('/internal/phone-return', 'POST', $in, [], [], ['HTTP_ACCEPT' => 'application/json']);
        $r->setUserResolver(fn () => $user);
        return $r;
    }

    private static function refund(object $user, int $id, int $return, string $way, int $pence, bool $keep): void
    {
        $refund = (int) app(RaReturnsController::class)->refund(self::asked($user, ['method' => self::TENDER[$way], 'amount_pence' => $pence, 'reference' => 'Bulk return '.$id, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()]), $return)->getData(true)['refund_id'];
        app(RaFinancialController::class)->completeRefund(self::asked($user, ['settlement_reference' => 'Bulk return '.$id, 'settlement_evidence' => $keep ? 'No money left the shop: it was kept on the customer\'s account.' : 'Recorded by staff on bulk return '.$id.' as paid by '.mb_strtolower(self::MONEY[$way]).'.', 'confirmed_externally' => true]), $refund);
    }

    /** A payment in from the customer that no money moved for: it stays on their account. */
    private static function keep(object $user, int $shop, int $branch, int $customer, string $way, int $pence, string $note, int $id): void
    {
        $a = Accounts::forCustomer($shop, $customer) ?? PhoneTrade::no('This customer has no account line. Choose cash, card or bank transfer.', 'money');
        $key = (string) \Illuminate\Support\Str::uuid();
        $m = DB::table('ra_account_money')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'account_id' => $a->id, 'direction' => 'in', 'method' => $way, 'bank_account_id' => null, 'pence' => $pence, 'left_pence' => $pence, 'paid_on' => now('Europe/London')->toDateString(),
            'note' => $note, 'allocations' => '[]', 'request_key' => $key, 'request_hash' => hash('sha256', $key), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        if ($way === 'cash') RaRetailCashLedger::accountCash($shop, $branch, $pence, (int) $user->id, 'Kept from return '.$id, 'Account payment #'.$m);
    }

    /** The way most of this sale was paid. */
    private static function paidBy(int $sale): string
    {
        $m = DB::table('ra_payments')->where('ra_sale_id', $sale)->whereIn('method', self::TENDER)->groupBy('method')->orderByRaw('SUM(amount_pence) DESC')->value('method');
        return array_search($m, self::TENDER, true) ?: 'bank';
    }

    // ---------------------------------------------------------------- back to a supplier

    /** @return array{rows: list<object>, bad: array<string, string>, pence: int} */
    public static function forSupplier(int $shop, array $branches, int $supplier, array $serials, ?int $each, array $credits = []): array
    {
        if (!$serials) PhoneTrade::no('Scan or type at least one IMEI.', 'imeis');
        if (count($serials) > ($max = (int) config('ra_phone_trade.max_costs'))) PhoneTrade::no("Do up to $max phones at a time. This list has ".count($serials).'.', 'imeis');
        $found = PhoneStock::dress($shop, PhoneStock::query($shop, $branches)->addSelect('i.ra_po_supplier_id')->whereIn('u.serial', $serials)->get())->keyBy('serial');
        $web = DB::table('ra_stripe_stock_reservations')->where('ra_shop_id', $shop)->where('status', 'reserved')->whereIn('serial', $serials)->pluck('serial')->flip();
        $rows = []; $bad = [];
        foreach ($serials as $s) {
            $u = $found->get($s);
            $why = match (true) {
                !$u => 'It is not in your stock.',
                !in_array($u->status, PhoneMoves::owned(), true) => 'It is not in your stock: '.mb_strtolower(PhoneMoves::name($u->status)).'.',
                (int) $u->ra_po_supplier_id !== $supplier => $u->supplier ? "It came from $u->supplier." : 'It has no supplier on record.',
                isset($web[$s]) => 'It is reserved for an online order.',
                $each === null && !isset($credits[$s]) && $u->purchase === null => 'It has no purchase price. Type a credit for each phone, or add its price first.',
                default => null,
            };
            if ($why) { $bad[$s] = $why; continue; }
            $u->usual = $each ?? (int) $u->purchase;
            $u->credit = $credits[$s] ?? $u->usual;
            $rows[] = $u;
        }
        return ['rows' => $rows, 'bad' => $bad, 'pence' => array_sum(array_map(fn ($u) => (int) $u->credit, $rows)), 'usual' => array_sum(array_map(fn ($u) => (int) $u->usual, $rows))];
    }

    /** Accessories going back to a supplier, each with its credit. @param list<array> $items @return list<object> */
    public static function goods(int $shop, int $branch, array $items): array
    {
        $things = [];
        foreach ($items as $i) {
            $p = $i['product_id'] ? DB::table('ra_products')->where('ra_shop_id', $shop)->where('serialized', 0)->where('id', $i['product_id'])->first(['id', 'name', 'cost_pence']) : null;
            if (!$p) PhoneTrade::no('Pick '.$i['name'].' from the list. Nothing was returned.', 'items');
            $each = $i['each'] ?? ($p->cost_pence === null ? null : (int) $p->cost_pence);
            if ($each === null) PhoneTrade::no("Type the credit for each $p->name. Nothing was returned.", 'items');
            $here = (int) DB::table('ra_stocks')->where('ra_shop_id', $shop)->where('ra_branch_id', $branch)->where('ra_product_id', $p->id)->value('quantity');
            if ($i['quantity'] > $here) PhoneTrade::no("Only $here of $p->name in stock at that branch. Nothing was returned.", 'items');
            $things[] = (object) ['id' => (int) $p->id, 'name' => $p->name, 'q' => (int) $i['quantity'], 'pence' => $each * $i['quantity']];
        }
        return $things;
    }

    /** $d: supplier_id, each, reference, reason, returned_on, expect, request_key; credits (IMEI => pence), items (accessories, with branch to take them from); way: account, cash, card or bank, with less and plus in pence */
    public static function sendBack(object $user, int $shop, array $branches, array $serials, array $d): object
    {
        $supplier = (int) $d['supplier_id'];
        $way = $d['way'] ?? 'account'; $less = (int) ($d['less'] ?? 0); $plus = (int) ($d['plus'] ?? 0);
        $extra = $way !== 'account' || $less || $plus;
        $credits = array_filter($d['credits'] ?? [], fn ($p) => $p !== null); $items = $d['items'] ?? [];
        if (($extra && !PhoneNames::on()) || (($credits || $items) && !self::more())) PhoneTrade::no('This needs the newest update of the POS first.', 'way');
        $hash = hash('sha256', json_encode(['supplier', $supplier, $serials, $d['each'], $d['reference'], $d['reason'], $d['returned_on'], ...($extra ? [$way, $less, $plus, $d['bank_account_id'] ?? null] : []), ...($credits || $items ? ['more', $credits, $items, $d['branch'] ?? 0] : [])]));
        return DB::transaction(function () use ($user, $shop, $branches, $serials, $d, $supplier, $hash, $way, $less, $plus, $extra, $credits, $items) {
            if ($was = self::before($shop, $d['request_key'], $hash)) return $was;
            if (!DB::table('ra_po_suppliers')->where('ra_shop_id', $shop)->where('id', $supplier)->exists()) PhoneTrade::no('Choose a supplier from your list.', 'supplier_id');
            $lock = DB::table('ra_serial_units')->where('ra_shop_id', $shop)->whereIn('serial', $serials)->lockForUpdate()->get()->keyBy('id');
            $list = $serials || !$items ? self::forSupplier($shop, $branches, $supplier, $serials, $d['each'], $credits) : ['rows' => [], 'bad' => [], 'pence' => 0, 'usual' => 0];
            if ($list['bad']) PhoneTrade::no(array_key_first($list['bad']).': '.reset($list['bad']).' Take it off the list. Nothing was returned.', 'imeis');
            if ((int) $d['expect'] !== $list['usual']) PhoneTrade::no('The credit is now '.PhoneTrade::money($list['usual']).'. Check it and press the button again.', 'imeis');
            $branch = (int) ($list['rows'][0]->ra_branch_id ?? $d['branch'] ?? 0);
            if (!in_array($branch, $branches, true)) PhoneTrade::no('Choose the branch the accessories are at.', 'branch_id');
            $things = self::goods($shop, $branch, $items);
            $goods = $list['pence'] + array_sum(array_column($things, 'pence'));
            $total = $goods + $plus - $less;
            if ($total < 0) PhoneTrade::no('What they take off is more than the goods are worth.', 'less');
            $id = DB::table('ra_phone_returns')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'kind' => 'supplier', 'ra_po_supplier_id' => $supplier, 'returned_on' => $d['returned_on'], 'reference' => PhoneTrade::clean($d['reference'], 100) ?: null,
                'reason' => PhoneTrade::clean($d['reason'], 300) ?: null, 'unit_count' => count($list['rows']), 'pence' => $total, 'request_key' => $d['request_key'], 'request_hash' => $hash, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()] + ($extra ? ['less_pence' => $less ?: null, 'plus_pence' => $plus ?: null, 'money' => $way] : []) + ($things ? ['other_count' => array_sum(array_column($things, 'q'))] : []));
            foreach ($things as $x) {
                \App\Services\RaStockCount::adjust($shop, $branch, (int) $user->id, ['product_id' => $x->id, 'change' => -$x->q, 'reason' => 'supplier_return']);
                DB::table('ra_phone_return_items')->insert(['ra_shop_id' => $shop, 'ra_phone_return_id' => $id, 'ra_product_id' => $x->id, 'name' => mb_substr($x->name, 0, 180), 'quantity' => $x->q, 'pence' => $x->pence, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach ($list['rows'] as $r) {
                $u = $lock[$r->id];
                if ($u->status === 'in_stock') PhoneMoves::count($u, (int) $u->ra_product_id, -1, (int) $user->id, 'supplier_return');
                DB::table('ra_serial_units')->where('id', $u->id)->update(['status' => 'returned_to_supplier', 'updated_at' => now()]);
                PhoneTrade::event($shop, (int) $u->id, (int) $user->id, 'move', PhoneMoves::name($u->status), 'Supplier', "Supplier return $id");
                DB::table('ra_phone_return_units')->insert(['ra_phone_return_id' => $id, 'ra_serial_unit_id' => $u->id, 'pence' => (int) $r->credit]);
                // The shop no longer has it, so an unused margin VAT record for it is closed.
                foreach (DB::table('ra_margin_evidence')->where('ra_shop_id', $shop)->where('serial', $u->serial)->whereNull('ra_sale_line_id')->where('eligibility_status', '!=', 'rejected')->get(['id', 'notes']) as $e)
                    DB::table('ra_margin_evidence')->where('id', $e->id)->update(['eligibility_status' => 'rejected', 'notes' => trim("$e->notes Returned to supplier, return $id."), 'updated_at' => now()]);
            }
            // Money they gave back is written on their account, so the return and the money cancel out there.
            if ($way !== 'account' && $total) {
                Accounts::sync($shop);
                $account = (int) DB::table('ra_trade_accounts')->where('ra_shop_id', $shop)->whereNull('merged_into')->where('ra_po_supplier_id', $supplier)->value('id');
                $h = hash('sha256', $d['request_key'].'|refund');
                Accounts::money($user, $shop, $branch, $account, 'in', ['amount' => sprintf('%d.%02d', intdiv($total, 100), $total % 100), 'method' => $way, 'bank_account_id' => $d['bank_account_id'] ?? null, 'paid_on' => $d['returned_on'], 'note' => "Refund for supplier return $id",
                    'request_key' => substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12)]);
            }
            PhoneTrade::audit($shop, (int) $user->id, 'phones.supplier_return', ['return' => $id, 'supplier_id' => $supplier, 'phones' => count($list['rows']), 'accessories' => count($things), 'pence' => $total, 'money' => $way]);
            return DB::table('ra_phone_returns')->where('id', $id)->first();
        }, 3);
    }
}
