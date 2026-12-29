<?php

namespace App\Services\Phones;

use App\Models\User;
use App\Services\Connections\RaDeviceChecks;
use App\Support\TestCopy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Auth, DB};

/**
 * Plays a shop's old POS records into an empty test copy, in date order, through the same code the pages use, so stock, balances, returns
 * and reports come out the normal way. Everything is compared with the old figures at the end; one difference and nothing is kept.
 * The records come from a private file on the server and are real people's: nothing here prints a name, IMEI or note.
 */
final class OldRecords
{
    private const NAMES = ['Customers and suppliers', 'All phones', 'Extra costs', 'Deliveries', 'Sales', 'Sale lines', 'Returns'];

    private array $unit = [];

    private function __construct(private readonly int $shop, private readonly int $branch, private readonly User $owner, private readonly array $d) {}

    /** @return array<string, array{0: string|int, 1: string|int}> what the old POS says beside what ours says now */
    public static function load(int $shop, array $d, bool $keep): array
    {
        if (!TestCopy::is($shop)) PhoneTrade::no('Old records go into a test copy only.');
        foreach (self::NAMES as $n) if (!is_array($d[$n] ?? null) || !$d[$n]) PhoneTrade::no("The file has no list called $n.");
        foreach (['ra_customers', 'ra_po_suppliers', 'ra_products', 'ra_serial_units', 'ra_sales', 'ra_repairs', 'ra_account_money'] as $t) if (DB::table($t)->where('ra_shop_id', $shop)->exists()) PhoneTrade::no('This copy already holds records. Nothing was changed.');
        if (PhoneTrade::vat($shop)) PhoneTrade::no('This copy is set to VAT registered, so its sales need a tax decision first.');
        $owner = User::where('ra_shop_id', $shop)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->firstOrFail();
        $me = new self($shop, (int) DB::table('ra_branches')->where('ra_shop_id', $shop)->where('is_active', 1)->orderBy('id')->value('id'), $owner, $d);
        $was = Auth::user();
        Auth::setUser($owner); // a signed-in copy can't reach anyone outside
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $me->play();
            Carbon::setTestNow(); CarbonImmutable::setTestNow();
            $out = $me->compare();
            $same = !array_filter($out, fn ($r) => (string) $r[0] !== (string) $r[1]);
            if ($keep && $same) {
                PhoneTrade::audit($shop, $owner->id, 'test_copy.old_records', ['phones' => count($d['All phones']), 'sales' => count($d['Sales'])]);
                DB::commit();
            } else DB::rollBack();
            return $out + ['Kept' => $keep ? ['yes', $same ? 'yes' : 'no'] : ['', '']];
        } catch (\Throwable $e) { DB::rollBack($level); throw $e; } finally {
            Carbon::setTestNow(); CarbonImmutable::setTestNow();
            $was ? Auth::setUser($was) : Auth::guard()->forgetUser();
        }
    }

    private static function at(string $t): CarbonImmutable { return CarbonImmutable::parse($t, 'Europe/London')->utc(); }

    private static function p(mixed $v): int { return (int) round((float) $v * 100); }

    private static function plain(int $p): string { return number_format($p / 100, 2, '.', ''); }

    private function key(string $what): string
    {
        $h = hash('sha256', "old|$this->shop|$what");
        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12);
    }

    private function play(): void
    {
        $d = $this->d;
        $phones = collect($d['All phones']); $lines = collect($d['Sale lines'])->groupBy('Sale');
        $customer = $supplier = [];
        foreach ($d['Customers and suppliers'] as $a) {
            $t = self::at($a['Created']);
            $row = ['ra_shop_id' => $this->shop, 'name' => PhoneTrade::clean($a['Company'], 160), 'phone' => $a['Mobile'] ?: ($a['Phone'] ?: null), 'email' => $a['Email'] ?: null, 'created_at' => $t, 'updated_at' => $t];
            if ($a['Type'] === 'Supplier') $supplier[$a['Company']] = (int) DB::table('ra_po_suppliers')->insertGetId($row);
            else $customer[$a['Company']] = (int) DB::table('ra_customers')->insertGetId($row);
        }
        Accounts::sync($this->shop);
        foreach ($d['Customers and suppliers'] as $a) DB::table('ra_trade_accounts')->where('ra_shop_id', $this->shop)->where($a['Type'] === 'Supplier' ? 'ra_po_supplier_id' : 'ra_customer_id', $supplier[$a['Company']] ?? $customer[$a['Company']])
            ->update(['contact' => PhoneTrade::clean($a['Contact'], 160) ?: null, 'company_number' => $a['Company no'] ?: null, 'vat_number' => $a['Vat no'] ?: null, 'created_at' => self::at($a['Created'])]);
        // The words on the shop's latest invoices.
        if ($terms = trim((string) (collect($d['Sales'])->sortBy('Date')->last()['Terms'] ?? ''))) DB::table('ra_trade_settings')->updateOrInsert(['ra_shop_id' => $this->shop], ['invoice_terms' => $terms, 'created_at' => now(), 'updated_at' => now()]);

        // One line of time. A phone is booked in before its first sale, even where the old POS shows the two the wrong way round.
        $first = collect($d['Sale lines'])->groupBy('IMEI')->map(fn ($g) => $g->min('Date'));
        $came = $phones->mapWithKeys(fn ($p) => [$p['IMEI'] => isset($first[$p['IMEI']]) && $first[$p['IMEI']] <= $p['Date in'] ? self::at($first[$p['IMEI']])->subMinute() : self::at($p['Date in'])]);
        $do = [];
        foreach ($d['Deliveries'] as $x) { $mine = $phones->where('Delivery', $x['Old ID'])->sortBy('Date in')->values(); $do[] = [$mine->map(fn ($p) => $came[$p['IMEI']])->min(), 0, fn () => $this->delivery($x, $mine, $came, $supplier)]; }
        foreach ($d['Extra costs'] as $x) $do[] = [self::at($x['Date']), 1, fn () => PhoneStock::cost($this->shop, $this->unit[$x['IMEI']], $this->owner->id, self::p($x['Amount']), PhoneTrade::clean($x['Description'], 120) ?: 'Extra cost')];
        foreach ($d['Sales'] as $x) $do[] = [self::at($x['Date']), 2, fn () => $this->sale($x, $lines[$x['Old ID']] ?? collect(), $customer)];
        foreach ($d['Returns'] as $x) $do[] = [self::at($x['Date']), 3, fn () => $this->back($x)];
        usort($do, fn ($a, $b) => [$a[0]->getTimestamp(), $a[1]] <=> [$b[0]->getTimestamp(), $b[1]]);
        foreach ($do as [$when, , $run]) { Carbon::setTestNow($when); CarbonImmutable::setTestNow($when); $run(); }
    }

    private function delivery(array $x, $mine, $came, array $supplier): void
    {
        // One IMEI isn't 15 digits in the old POS. It goes in under a stand-in, then gets the number as it was recorded.
        $odd = [];
        $rows = $mine->map(function ($p) use (&$odd) {
            $s = $p['IMEI'];
            if (!preg_match('/^\d{15}$/D', $s) || !RaDeviceChecks::normalise($s)) $odd[$s = 'OLD-'.$p['Old item ID'].'-X'] = $p['IMEI'];
            return ['type' => isset($odd[$s]) ? 'Tablet' : $p['Category'], 'make' => $p['Make'], 'model' => $p['Model'], 'capacity' => $p['Capacity'], 'colour' => $p['Colour'], 'grade' => $p['Grade'], 'imei' => $s,
                'purchase' => self::plain(self::p($p['Purchase cost'])), 'sale' => (string) $p['Asking price'] === '' ? '' : self::plain(self::p($p['Asking price'])), 'info' => (string) $p['Label note'], 'tax' => ''];
        })->all();
        $batch = PhoneStock::save($this->shop, $this->branch, $this->owner->id, $rows, ['supplier_id' => $supplier[$x['Supplier']], 'new_supplier' => null, 'reference' => 'Old delivery '.$x['Old ID'], 'received_on' => substr($x['Date'], 0, 10),
            'note' => (string) $x['Note'], 'expected' => (int) $x['Quantity expected'], 'request_key' => $this->key('delivery'.$x['Old ID'])]);
        $kind = $mine->pluck('Category', 'IMEI');
        foreach ($odd as $s => $real) {
            $u = DB::table('ra_serial_units')->where('ra_shop_id', $this->shop)->where('serial', $s)->first(['id', 'ra_product_id']);
            DB::table('ra_serial_units')->where('id', $u->id)->update(['serial' => $real]);
            DB::table('ra_stock_movements')->where('ra_shop_id', $this->shop)->where('serial', $s)->update(['serial' => $real]);
            DB::table('ra_phone_products')->where('ra_product_id', $u->ra_product_id)->update(['type' => $kind[$real]]);
        }
        foreach ($mine as $p) {
            $id = $this->unit[$p['IMEI']] = (int) DB::table('ra_serial_units')->where('ra_shop_id', $this->shop)->where('serial', $p['IMEI'])->value('id');
            DB::table('ra_serial_units')->where('id', $id)->update(['created_at' => $came[$p['IMEI']]]);
            DB::table('ra_unit_details')->where('ra_serial_unit_id', $id)->update(['placed_at' => $came[$p['IMEI']]]);
            PhoneTrade::event($this->shop, $id, $this->owner->id, 'old-pos-number', null, (string) $p['Old item ID'], 'Code '.$p['SKU']);
        }
    }

    private function sale(array $x, $lines, array $customer): void
    {
        $pay = ['Credit' => 'account', 'Card' => 'card', 'Cash' => 'cash', 'Split' => 'split'][$x['Payment']] ?? PhoneTrade::no('Old sale '.$x['Old ID'].' was paid in a way we don\'t know.');
        $sum = fn (string $k) => self::p($x[$k]) ? self::plain(self::p($x[$k])) : '';
        // Paid in full one way, but the old POS left part of it on their account: record both parts.
        if (in_array($pay, ['card', 'cash'], true) && self::p($x['On credit'])) $pay = 'split';
        PhoneSale::save($this->owner, $this->shop, $this->branch, ['token' => $this->key('sale'.$x['Old ID']), 'customer_id' => $customer[$x['Customer']], 'lines' => $lines->map(fn ($l) => ['s' => $l['IMEI'], 'p' => self::plain(self::p($l['Sold for'])), 'q' => 1])->values()->all(),
            'pay' => $pay, 'expect' => self::p($x['Grand total']), 'sale_type' => (string) $x['Sale type'], 'note' => 'Old POS sale '.$x['Old ID']] + ($pay === 'split' ? ['cash' => $sum('Cash'), 'card' => $sum('Card'), 'bank' => $sum('Bank')] : []));
    }

    private function back(array $x): void
    {
        PhoneReturns::takeBack($this->owner, $this->shop, [$this->branch], [$x['IMEI']], ['place' => 'in_stock', 'money' => 'account', 'reason' => 'Old POS return '.$x['Old ID'], 'category' => 'other', 'expect' => self::p($x['Refund amount']), 'request_key' => $this->key('return'.$x['Old ID'])]);
    }

    /** Counted again from our own tables and pages, not from what was sent in. */
    private function compare(): array
    {
        $d = $this->d; $n = fn (string $t) => DB::table($t)->where('ra_shop_id', $this->shop);
        $m = fn ($v) => PhoneTrade::money((int) $v); $sum = fn (string $list, string $k) => array_sum(array_map(fn ($r) => self::p($r[$k]), $d[$list]));
        $paid = fn (string $how) => DB::table('ra_payments as p')->join('ra_sales as s', 's.id', '=', 'p.ra_sale_id')->where('s.ra_shop_id', $this->shop)->where('p.method', $how)->sum('p.amount_pence');
        $lines = DB::table('ra_sale_lines as l')->join('ra_sales as s', 's.id', '=', 'l.ra_sale_id')->where('s.ra_shop_id', $this->shop);
        $stock = collect($d['All phones'])->where('Status', 'In stock');
        $cost = PhoneStock::dress($this->shop, PhoneStock::query($this->shop, [$this->branch])->get())->keyBy('serial');
        $bal = Accounts::balances($this->shop); $names = Accounts::query($this->shop)->get(['a.id', 'c.name', 's.name'])->pluck('id', 'name'); $right = 0;
        foreach ($d['Customers and suppliers'] as $a) if (($bal[(int) ($names[PhoneTrade::clean($a['Company'], 160)] ?? 0)] ?? 0) === self::p($a['Balance (plus = owes the shop)'])) $right++;
        [$from, $to] = [substr(min(array_column($d['Sales'], 'Date')), 0, 10), substr(max(array_column($d['Sales'], 'Date')), 0, 10)];
        $report = PhoneReports::activity($this->shop, [$this->branch], 'imeis', $from, $to)['rows'];
        return [
            'Phones' => [count($d['All phones']), $n('ra_serial_units')->count()],
            'Phones in stock' => [$stock->count(), $n('ra_serial_units')->where('status', 'in_stock')->count()],
            'Same phones in stock' => [$stock->count(), $n('ra_serial_units')->where('status', 'in_stock')->whereIn('serial', $stock->pluck('IMEI'))->count()],
            'Stock count' => [$stock->count(), (int) $n('ra_stocks')->sum('quantity')],
            'Phones with the right cost' => [count($d['All phones']), collect($d['All phones'])->filter(fn ($p) => $cost[$p['IMEI']]->cost === self::p($p['Total cost']))->count()],
            'Extra costs' => [count($d['Extra costs']), $n('ra_unit_costs')->whereNull('removed_at')->count()],
            'Extra costs total' => [$m($sum('Extra costs', 'Amount')), $m($n('ra_unit_costs')->whereNull('removed_at')->sum('pence'))],
            'Deliveries' => [count($d['Deliveries']), $n('ra_phone_batches')->count()],
            'Deliveries total' => [$m($sum('Deliveries', 'Total cost')), $m($n('ra_phone_batches')->sum('cost_pence'))],
            'Sales' => [count($d['Sales']), $n('ra_sales')->where('status', 'completed')->count()],
            'Sales at the same time' => [count($d['Sales']), DB::table('ra_sales as s')->join('ra_sale_extras as e', 'e.ra_sale_id', '=', 's.id')->where('s.ra_shop_id', $this->shop)->get(['s.created_at', 'e.note'])->filter(fn ($s) => (string) self::at(collect($d['Sales'])->firstWhere('Old ID', (int) substr($s->note, 13))['Date'])->toDateTimeString() === (string) $s->created_at)->count()],
            'Phones on sales' => [count($d['Sale lines']), (clone $lines)->count()],
            'Sales total' => [$m($sum('Sales', 'Grand total')), $m($n('ra_sales')->sum('total_pence'))],
            'Cost of phones sold' => [$m($sum('Sale lines', 'Cost with extras')), $m($report->sum(fn ($r) => $r[7]))],
            'Taken in cash' => [$m($sum('Sales', 'Cash')), $m($paid('cash'))],
            'Taken by card' => [$m($sum('Sales', 'Card')), $m($paid('card_recorded'))],
            'Returns' => [count($d['Returns']), $n('ra_phone_returns')->count()],
            'Returns total' => [$m($sum('Returns', 'Refund amount')), $m($n('ra_phone_returns')->sum('pence'))],
            'Customers and suppliers' => [count($d['Customers and suppliers']), $n('ra_customers')->count() + $n('ra_po_suppliers')->count()],
            'Balances that match' => [count($d['Customers and suppliers']), $right],
        ];
    }
}
