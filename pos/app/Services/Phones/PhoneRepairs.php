<?php

namespace App\Services\Phones;

use App\Http\Controllers\{RaFinancialController, RaOperationsController, RaReturnsController};
use App\Services\{RaCustomerRecords, RaRepairAftercare, RaRepairPickupCodes, RaRetailTenderService};
use App\Services\Till\RaTillExtras;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Many devices in one booking and many repairs in one handover. Each device is an ordinary repair ticket, so the ticket page, the
 * board, messages and reports work as before; this class only does several at once.
 */
final class PhoneRepairs
{
    public const MAX = 50;
    public const OUTCOMES = ['repaired' => 'Repaired', 'not_repaired' => 'Not repaired'];
    public const WAYS = ['customer_collection' => 'The customer', 'authorized_representative' => 'Someone they sent', 'courier' => 'Courier or post'];

    public static function on(): bool
    {
        return Schema::hasTable('ra_phone_repairs') && Schema::hasTable('ra_till_extras');
    }

    // ---------------------------------------------------------------- booking in

    /** One ticket for each device. Returns the booking. */
    public static function book(Request $r, int $shop, int $branch, array $d): int
    {
        $user = $r->user();
        $rows = [];
        foreach (array_values($d['items']) as $n => $i) {
            $at = 'Device '.($n + 1).': ';
            $x = ['make' => PhoneTrade::clean($i['make'] ?? '', 100), 'model' => PhoneTrade::clean($i['model'] ?? '', 130), 'imei' => PhoneTrade::clean($i['imei'] ?? '', 120), 'fault' => trim(mb_substr((string) ($i['fault'] ?? ''), 0, 1000)), 'note' => trim(mb_substr((string) ($i['note'] ?? ''), 0, 1000)),
                'pin' => trim((string) ($i['pin'] ?? '')), 'due' => $i['due'] ?? null, 'warranty' => (int) ($i['warranty'] ?? 90)];
            foreach (['make' => 'the make', 'model' => 'the model', 'fault' => 'the fault'] as $k => $w) if ($x[$k] === '') PhoneTrade::no($at."type $w.", 'items');
            $x['pence'] = PhoneTrade::pence((string) ($i['cost'] ?? ''), 'the charge', 'items') ?? 0;
            if ($x['pin'] !== '' && RaRepairAftercare::passcodesOn()) {
                $x['kind'] = match (true) { (bool) preg_match('/^[1-9]([\s,\-]+[1-9]){3,8}$/D', $x['pin']) => 'pattern', (bool) preg_match('/^\d{4,16}$/D', $x['pin']) => 'pin', default => 'password' };
                RaRepairAftercare::normaliseSecret($x['kind'], $x['pin']);
            }
            $rows[] = $x;
        }
        if (!$rows) PhoneTrade::no('Add at least one device.', 'items');
        return DB::transaction(function () use ($r, $user, $shop, $branch, $d, $rows) {
            DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
            if ($was = DB::table('ra_phone_repair_bookings')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->value('id')) return (int) $was; // pressed twice
            $customer = (int) ($d['customer_id'] ?? 0);
            if ($customer) { if (!DB::table('ra_customers')->where('ra_shop_id', $shop)->where('id', $customer)->exists()) PhoneTrade::no('Choose the customer from the list.', 'customer'); }
            else {
                if (PhoneTrade::clean($d['name'] ?? '', 160) === '') PhoneTrade::no('Choose the customer, or type a name.', 'customer');
                $name = PhoneTrade::clean($d['name'], 160); $phone = PhoneTrade::clean($d['phone'] ?? '', 40); $dig = fn ($v) => preg_replace('/\D/', '', (string) $v);
                // The same name and mobile as one saved customer is that customer.
                $same = $dig($phone) === '' ? collect() : DB::table('ra_customers')->where('ra_shop_id', $shop)->whereNull('merged_into_id')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->get(['id', 'phone'])->filter(fn ($c) => $dig($c->phone) === $dig($phone));
                try { $customer = $same->count() === 1 ? (int) $same->first()->id : (int) app(RaCustomerRecords::class)->createForBooking($r, $branch, ['name' => $name, 'phone' => $phone ?: null, 'email' => null])['customer_id']; }
                catch (\Illuminate\Validation\ValidationException) { PhoneTrade::no('A customer with this mobile or name is already saved. Choose them from the list, or check the mobile.', 'customer'); }
            }
            $id = DB::table('ra_phone_repair_bookings')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'user_id' => $user->id, 'note' => trim(mb_substr((string) ($d['note'] ?? ''), 0, 500)) ?: null, 'request_key' => $d['request_key'], 'created_at' => now(), 'updated_at' => now()]);
            foreach ($rows as $n => $x) {
                $t = DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'created_by' => $user->id, 'device_brand' => $x['make'], 'device_model' => $x['model'], 'imei_serial' => $x['imei'] ?: null, 'fault' => $x['fault'], 'notes' => $x['note'] ?: null,
                    'quote_pence' => $x['pence'], 'status' => 'pending', 'due_date' => $x['due'] ?: null, 'warranty_days' => $x['warranty'], 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_repair_events')->insert(['ra_repair_id' => $t, 'user_id' => $user->id, 'old_status' => null, 'new_status' => 'pending', 'note' => 'Booking '.$id.', device '.($n + 1).' of '.count($rows), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('ra_phone_repairs')->insert(['ra_repair_id' => $t, 'ra_shop_id' => $shop, 'ra_phone_repair_booking_id' => $id, 'booked_pence' => $x['pence'], 'created_at' => now(), 'updated_at' => now()]);
                if (isset($x['kind'])) RaRepairAftercare::savePasscode(DB::table('ra_repairs')->where('id', $t)->first(), $x['kind'], $x['pin'], (int) $user->id);
            }
            PhoneTrade::audit($shop, (int) $user->id, 'repairs.booked_together', ['booking' => $id, 'devices' => count($rows)]);
            return (int) $id;
        }, 3);
    }

    // ---------------------------------------------------------------- finding

    /** A scanned label (RA-R16), a ticket number, or the IMEI of the newest open repair. */
    public static function find(int $shop, array $branches, string $q): ?object
    {
        $q = trim($q);
        if (strlen($q) < 14 && ($t = RaTillExtras::findRepair($shop, $branches, $q))) return $t;
        return $q === '' ? null : DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->where('imei_serial', $q)->orderByRaw("CASE WHEN status IN ('collected', 'cancelled') THEN 1 ELSE 0 END")->orderByDesc('id')->first();
    }

    /** Why this repair can't be handed over here, or null. */
    public static function problem(object $t): ?string
    {
        $n = 'Repair '.self::code((int) $t->id);
        return match (true) {
            $t->status === 'collected' => "$n was already handed over.",
            $t->status === 'cancelled' => "$n is cancelled.",
            DB::table('ra_repair_issued_invoices')->where('ra_repair_id', $t->id)->whereNotIn('status', ['cancelled', 'void', 'voided'])->exists() => "$n has its own invoice. Hand it over from its own page.",
            app(RaRepairPickupCodes::class)->enabled((int) $t->ra_shop_id) => "$n needs the customer's pickup code. Hand it over from its own page.",
            default => null,
        };
    }

    public static function code(int $id): string
    {
        return 'RA-R'.$id;
    }

    /** The repair as the handover page shows it. */
    public static function row(object $t): array
    {
        return ['id' => (int) $t->id, 'code' => self::code((int) $t->id), 'name' => trim($t->device_brand.' '.$t->device_model), 'imei' => (string) $t->imei_serial, 'fault' => Str::limit((string) $t->fault, 120), 'status' => self::status($t->status), 'done' => in_array($t->status, ['ready', 'completed'], true), 'charge' => (int) $t->quote_pence, 'paid' => RaTillExtras::repairPaid($t),
            'customer' => (int) $t->ra_customer_id, 'person' => (string) DB::table('ra_customers')->where('id', $t->ra_customer_id)->value('name'), 'branch' => (int) $t->ra_branch_id];
    }

    public static function status(string $s): string
    {
        return ['collected' => 'Handed over'][$s] ?? (\App\Services\Tickets\RaTicketTools::STAGES[$s][0] ?? ucfirst(str_replace('_', ' ', $s)));
    }

    // ---------------------------------------------------------------- handing over

    /** $d: items [[id, charge, outcome]], receiver, method, note, extra, extra_name, pay..., back_by, expect, expect_back, request_key */
    public static function handOver(object $user, int $shop, array $branches, array $d): object
    {
        try {
            return DB::transaction(fn () => self::give($user, $shop, $branches, $d), 3);
        } catch (HttpException $e) {
            if ($e->getStatusCode() >= 500 || $e->getStatusCode() === 404 || $e->getMessage() === '') throw $e;
            PhoneTrade::no($e->getMessage().' Nothing was handed over.', 'items');
        }
    }

    private static function give(object $user, int $shop, array $branches, array $d): object
    {
        DB::table('ra_shops')->where('id', $shop)->lockForUpdate()->first(['id']);
        if ($was = DB::table('ra_phone_handovers')->where('ra_shop_id', $shop)->where('request_key', $d['request_key'])->first()) return $was; // pressed twice
        $want = collect($d['items'])->keyBy(fn ($i) => (int) $i['id']);
        $all = DB::table('ra_repairs')->where('ra_shop_id', $shop)->whereIn('ra_branch_id', $branches)->whereIn('id', $want->keys())->orderBy('id')->lockForUpdate()->get();
        if ($all->count() !== $want->count() || $all->isEmpty()) abort(404);
        if ($all->pluck('ra_customer_id')->unique()->count() > 1) PhoneTrade::no('These repairs belong to different customers. Hand over one customer at a time.', 'items');
        if ($all->pluck('ra_branch_id')->unique()->count() > 1) PhoneTrade::no('These repairs are at different branches. Hand over one branch at a time.', 'items');
        $receiver = PhoneTrade::clean($d['receiver'] ?? '', 160);
        if (mb_strlen($receiver) < 2) PhoneTrade::no('Type who is collecting.', 'receiver');
        $branch = (int) $all[0]->ra_branch_id; $customer = (int) $all[0]->ra_customer_id;
        $vat = PhoneTrade::vat($shop) ? 2000 : 0;
        $back = $due = 0; $lines = $items = $done = [];
        foreach ($all as $t) {
            if ($why = self::problem($t)) PhoneTrade::no($why, 'items');
            $i = $want[(int) $t->id]; $code = self::code((int) $t->id);
            $outcome = $i['outcome'] ?? '';
            if (!isset(self::OUTCOMES[$outcome])) PhoneTrade::no("$code: choose Repaired or Not repaired.", 'items');
            if ($outcome === 'repaired' && Schema::hasTable('ra_repair_qc_checks') && DB::table('ra_repair_qc_checks')->where('ra_repair_id', $t->id)->orderByDesc('id')->value('result') === 'fail') PhoneTrade::no("$code failed its last quality check. Record a pass first, or choose Not repaired.", 'items');
            if ($outcome === 'repaired' && ($parts ??= PhoneRules::shop($shop)['parts']) === 'yes' && !DB::table('ra_repair_parts')->where('ra_shop_id', $shop)->where('ra_repair_id', $t->id)->exists()) PhoneTrade::no("$code has no parts recorded. Add them on the repair first, or choose Not repaired.", 'items');
            $charge = PhoneTrade::pence((string) ($i['charge'] ?? ''), 'the charge', 'items') ?? 0;
            $note = [];
            if ($charge !== (int) $t->quote_pence) {
                if (!PhoneRules::may($user, 'prices')) PhoneTrade::no('The shop owner has not given you price changes.', 'items');
                DB::table('ra_repairs')->where('id', $t->id)->update(['quote_pence' => $charge, 'updated_at' => now()]);
                $note[] = 'Charge changed from '.PhoneTrade::money((int) $t->quote_pence).' to '.PhoneTrade::money($charge).' at handover.';
                PhoneTrade::audit($shop, (int) $user->id, 'repairs.charge_changed', ['repair' => (int) $t->id, 'was' => (int) $t->quote_pence, 'now' => $charge]);
                $t->quote_pence = $charge;
            }
            $paid = RaTillExtras::repairPaid($t);
            if ($paid > $charge) {
                // They paid more than it costs now: the earlier payment goes back in full and the new charge goes on this receipt.
                if (!PhoneRules::may($user, 'returns')) PhoneTrade::no('The shop owner has not given you refunds.', 'items');
                $back += self::giveBack($user, $shop, $t, (string) ($d['back_by'] ?? ''));
                if (($paid = RaTillExtras::repairPaid($t)) > 0) PhoneTrade::no("$code was partly paid another way. Refund it on its receipt first.", 'items');
            }
            if ($charge - $paid > 0) {
                $e = RaTillExtras::add($shop, $branch, (int) $user->id, 'repair', "Repair $code, ".trim($t->device_brand.' '.$t->device_model), $charge - $paid, 0, $vat, [], (int) $t->id);
                $items[] = ['product_id' => -(int) $e->id, 'quantity' => 1, 'serial' => '']; $lines[] = ['p' => $charge - $paid, 'tax' => null];
                $due += $charge - $paid;
            }
            $done[] = [$t, $outcome, $charge, $note];
        }
        $extra = PhoneTrade::pence((string) ($d['extra'] ?? ''), 'the extra charge', 'extra') ?? 0;
        if ($extra && !$items) PhoneTrade::no('An extra charge needs at least one repair to pay for. Put it on the repair\'s charge instead.', 'extra');
        $total = $due + $extra;
        if ((int) $d['expect'] !== $total || (int) $d['expect_back'] !== $back) PhoneTrade::no('The totals changed: '.PhoneTrade::money($total).' to pay'.($back ? ', '.PhoneTrade::money($back).' to give back' : '').'. Check them and press the button again.', 'items');
        $sale = $total ? self::pay($user, $shop, $branch, $customer, $total, $items, $lines, $extra, $d) : null;
        $id = DB::table('ra_phone_handovers')->insertGetId(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_customer_id' => $customer, 'user_id' => $user->id, 'ra_sale_id' => $sale, 'receiver' => $receiver, 'devices' => count($done), 'paid_pence' => $total, 'back_pence' => $back, 'note' => trim(mb_substr((string) ($d['note'] ?? ''), 0, 500)) ?: null, 'request_key' => $d['request_key'], 'created_at' => now(), 'updated_at' => now()]);
        foreach ($done as [$t, $outcome, $charge, $note]) {
            $receipt = $charge ? ($sale && DB::table('ra_till_extras')->where('ra_repair_id', $t->id)->where('ra_sale_id', $sale)->exists() ? $sale : RaTillExtras::repairReceipts((int) $t->id)->max('ra_sale_id')) : null;
            DB::table('ra_repair_handovers')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_repair_id' => $t->id, 'ra_repair_qc_approval_id' => Schema::hasTable('ra_repair_qc_approvals') ? DB::table('ra_repair_qc_approvals')->where('ra_repair_id', $t->id)->value('id') : null, 'handed_over_by' => $user->id, 'receiver_name' => $receiver, 'method' => $d['method'],
                'notes' => trim(implode(' ', array_merge($note, [(string) ($d['note'] ?? '')]))) ?: null, 'payment_basis' => $charge ? 'linked_sale' : 'no_charge', 'ra_sale_id' => $receipt, 'amount_due_pence' => $charge, 'identity_checked' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_repairs')->where('id', $t->id)->update(['status' => 'collected', 'updated_at' => now()]);
            DB::table('ra_repair_events')->insert(['ra_repair_id' => $t->id, 'user_id' => $user->id, 'old_status' => $t->status, 'new_status' => 'collected', 'note' => trim(self::OUTCOMES[$outcome].", handed to $receiver, handover $id. ".implode(' ', $note)), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_phone_repairs')->updateOrInsert(['ra_repair_id' => $t->id], ['ra_shop_id' => $shop, 'ra_phone_handover_id' => $id, 'outcome' => $outcome, 'updated_at' => now()]);
        }
        PhoneTrade::audit($shop, (int) $user->id, 'repairs.handed_over_together', ['handover' => $id, 'repairs' => $all->pluck('id')->all(), 'sale' => $sale, 'pence' => $total, 'back' => $back]);
        return DB::table('ra_phone_handovers')->where('id', $id)->first();
    }

    /** One receipt for all the repairs, recorded by the same code as the till. */
    private static function pay(object $user, int $shop, int $branch, int $customer, int $total, array $items, array $lines, int $extra, array $d): int
    {
        $pay = PhoneSale::payment($shop, $customer, $total, $d);
        $bank = Accounts::on($shop) && (($d['pay'] ?? '') === 'bank' || (($d['pay'] ?? '') === 'split' && trim((string) ($d['bank'] ?? '')) !== '')) ? Accounts::bank($shop, 'bank', $d['bank_account_id'] ?? null) : null;
        $banked = !$bank ? 0 : (isset($pay['tenders']) ? array_sum(array_map(fn ($t) => $t['method'] === 'bank_transfer_recorded' ? (int) PhoneTrade::pence($t['amount']) : 0, $pay['tenders'])) : $total);
        $in = Request::create('/internal/repair-handover', 'POST', ['branch_id' => $branch, 'customer_id' => $customer, 'checkout_token' => $d['request_key'], 'items' => $items] + $pay);
        $in->setUserResolver(fn () => $user);
        app(RaOperationsController::class)->completePhoneSale($in, ['lines' => $lines, 'sold_at' => null, 'charge' => $extra, 'charge_name' => $extra ? (PhoneTrade::clean($d['extra_name'] ?? '', 100) ?: 'Extra charge') : null, 'repairs' => true,
            'extras' => ['sale_type' => 'Shop', 'note' => trim(mb_substr((string) ($d['note'] ?? ''), 0, 1000)) ?: null, 'charge_pence' => $extra, 'charge_name' => $extra ? (PhoneTrade::clean($d['extra_name'] ?? '', 100) ?: 'Extra charge') : null]]);
        $sale = (int) DB::table('ra_checkout_requests')->where('ra_shop_id', $shop)->where('token', $d['request_key'])->value('ra_sale_id');
        if ($banked) DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->update(['bank_account_id' => $bank, 'bank_pence' => $banked]);
        return $sale;
    }

    /** Refunds everything taken at the till for one repair, through the same steps as the Returns page. Returns what goes back. */
    private static function giveBack(object $user, int $shop, object $t, string $way): int
    {
        $by = ['cash' => 'cash', 'card' => 'card_recorded', 'bank' => 'bank_transfer_recorded'][$way] ?? PhoneTrade::no('Choose how the money goes back.', 'back_by');
        abort_unless(config('ra_financial.actions_enabled', false), 403, 'Recording refunds is switched off for this POS.');
        $ask = function (array $in) use ($user) { $r = Request::create('/internal/repair-refund', 'POST', $in, [], [], ['HTTP_ACCEPT' => 'application/json']); $r->setUserResolver(fn () => $user); return $r; };
        $returns = app(RaReturnsController::class); $money = app(RaFinancialController::class);
        $why = 'Charge taken off repair '.self::code((int) $t->id); $sum = 0;
        $gone = DB::table('ra_sale_voids')->where('ra_shop_id', $shop)->where('status', '!=', 'rejected')->select('ra_sale_id');
        foreach (DB::table('ra_till_extras')->where('ra_repair_id', $t->id)->whereNotNull('ra_sale_id')->whereNotIn('ra_sale_id', $gone)->orderBy('id')->get() as $x) {
            if (DB::table('ra_sale_return_lines as l')->join('ra_sale_returns as r', 'r.id', '=', 'l.ra_sale_return_id')->where('l.ra_sale_line_id', $x->ra_sale_line_id)->where('r.status', '!=', 'rejected')->exists()) continue;
            $return = (int) $returns->store($ask(['sale_id' => (int) $x->ra_sale_id, 'reason' => $why, 'reason_category' => 'other', 'receipt_verified' => true, 'items' => [['sale_line_id' => (int) $x->ra_sale_line_id, 'quantity' => 1]]]))->getData(true)['return_id'];
            $line = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $return)->first();
            $returns->inspectCondition($ask(['condition' => 'good', 'notes' => 'Repair charge, no goods']), (int) $line->id);
            $returns->approve($ask(['condition_verified' => true, 'exception_reason' => $why]), $return);
            // There is nothing to put on a shelf.
            DB::table('ra_return_inspections')->insert(['ra_shop_id' => $shop, 'ra_sale_return_line_id' => $line->id, 'inspected_by' => $user->id, 'disposition' => 'discard', 'condition' => 'good', 'notes' => 'Repair charge, no goods', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_sale_return_lines')->where('id', $line->id)->update(['restock' => false, 'condition' => 'good', 'updated_at' => now()]);
            $account = app(RaRetailTenderService::class)->current($shop, (int) $x->ra_sale_id, true);
            $due = $account ? min((int) $line->amount_pence, (int) $account['available_refund_pence']) : (int) $line->amount_pence;
            if ($due < 1) continue;
            $refund = (int) $returns->refund($ask(['method' => $by, 'amount_pence' => $due, 'reference' => self::code((int) $t->id).' handover', 'idempotency_key' => (string) Str::uuid()]), $return)->getData(true)['refund_id'];
            $money->completeRefund($ask(['settlement_reference' => self::code((int) $t->id).' handover', 'settlement_evidence' => 'Recorded by staff at handover as given back by '.str_replace('_recorded', '', str_replace('_transfer', ' transfer', $by)).'.', 'confirmed_externally' => true]), $refund);
            $sum += $due;
        }
        return $sum;
    }

    // ---------------------------------------------------------------- lists and reports

    /** Tickets with the day they were repaired and handed over. */
    public static function tickets(int $shop, array $branches)
    {
        return DB::table('ra_repairs as r')->leftJoin('ra_customers as c', 'c.id', '=', 'r.ra_customer_id')->leftJoin('users as u', 'u.id', '=', 'r.assigned_to')->leftJoin('ra_repair_handovers as h', 'h.ra_repair_id', '=', 'r.id')->leftJoin('ra_phone_repairs as x', 'x.ra_repair_id', '=', 'r.id')
            ->where('r.ra_shop_id', $shop)->whereIn('r.ra_branch_id', $branches)
            ->select(['r.*', 'c.name as customer', 'c.phone', 'u.name as repairer', 'h.created_at as handed_at', 'h.receiver_name', 'x.outcome', 'x.ra_phone_repair_booking_id as booking', 'x.ra_phone_handover_id as handover'])
            ->selectSub(DB::table('ra_repair_events as e')->selectRaw('MIN(e.created_at)')->whereColumn('e.ra_repair_id', 'r.id')->whereIn('e.new_status', ['ready', 'completed']), 'repaired_at');
    }

    /** What was paid for each repair. Only repairs with a receipt are worked out. @return array<int, int> */
    public static function paid($tickets): array
    {
        $some = DB::table('ra_till_extras')->whereIn('ra_repair_id', $tickets->pluck('id'))->whereNotNull('ra_sale_id')->pluck('ra_repair_id')->merge(DB::table('ra_repair_sale_links')->whereIn('ra_repair_id', $tickets->pluck('id'))->pluck('ra_repair_id'))->flip();
        $out = [];
        foreach ($tickets as $t) if (isset($some[$t->id])) $out[$t->id] = RaTillExtras::repairPaid($t);
        return $out;
    }
}
