<?php
// Later changes from a shop's old POS into its test copies: one return and one open delivery, once only. Usage: php test-copies-add.php /app <shop> check|load /private/file.json
// Goes through the same code as the pages, each copy on its own; a copy whose totals differ from the old POS keeps nothing. Prints counts and totals, never a name or IMEI.
require $argv[1].'/vendor/autoload.php'; $app = require $argv[1].'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Services\Phones\{Accounts, PhoneReturns, PhoneTrade}; use Carbon\CarbonImmutable; use Illuminate\Support\Carbon; use Illuminate\Support\Facades\{Auth, DB};
$from = (int) $argv[2]; $keep = $argv[3] === 'load'; $d = json_decode((string) @file_get_contents($argv[4]), true); if (!is_array($d) || !isset($d['Returns'], $d['Open deliveries'], $d['after'])) exit("FAIL: data file\n");
$p = fn ($v) => (int) round((float) $v * 100); $at = fn ($t) => CarbonImmutable::parse($t, 'Europe/London')->utc();
$key = function (int $shop, string $what) { $h = hash('sha256', "old|$shop|$what"); return substr($h, 0, 8).'-'.substr($h, 8, 4).'-4'.substr($h, 13, 3).'-a'.substr($h, 17, 3).'-'.substr($h, 20, 12); };
$allOk = true;
foreach (App\Console\Commands\RaTestCopies::LABELS as $label) {
    $s = App\Models\RaShop::where('slug', "$label-copy-of-$from")->where('test_copy', true)->first(); if (!$s) { echo "$label: not made\n"; $allOk = false; continue; }
    $id = $s->id; $n = fn (string $t) => DB::table($t)->where('ra_shop_id', $id);
    $owner = App\Models\User::where('ra_shop_id', $id)->where('ra_role', 'owner')->where('ra_status', 'active')->orderBy('id')->firstOrFail(); Auth::setUser($owner);
    $branch = (int) $n('ra_branches')->where('is_active', 1)->orderBy('id')->value('id'); $level = DB::transactionLevel(); $did = [];
    DB::beginTransaction();
    try {
        foreach ($d['Returns'] as $x) {
            $k = $key($id, 'return'.$x['Old ID']); if ($n('ra_phone_returns')->where('request_key', $k)->exists()) { $did[] = 'return already there'; continue; }
            $sale = DB::table('ra_serial_units as u')->join('ra_sale_extras as e', 'e.ra_sale_id', '=', 'u.ra_sale_id')->where('u.ra_shop_id', $id)->where('u.serial', $x['IMEI'])->value('e.note');
            if ($sale !== 'Old POS sale '.$x['Old sale'] || $x['Paid back as'] !== 'Credit' || $x['Returned to'] !== 'Stock') throw new RuntimeException('the return does not fit the sale in this copy');
            $cost = fn () => DB::table('ra_unit_details as t')->join('ra_serial_units as u', 'u.id', '=', 't.ra_serial_unit_id')->where('u.ra_shop_id', $id)->where('u.serial', $x['IMEI'])->value('t.purchase_pence'); $was = $cost();
            Carbon::setTestNow($at($x['Date'])); CarbonImmutable::setTestNow($at($x['Date']));
            $r = PhoneReturns::takeBack($owner, $id, [$branch], [$x['IMEI']], ['place' => 'in_stock', 'money' => 'account', 'reason' => 'Old POS return '.$x['Old ID'], 'category' => 'other', 'expect' => $p($x['Refund amount']), 'request_key' => $k]);
            Carbon::setTestNow(); CarbonImmutable::setTestNow();
            if ($cost() !== $was) throw new RuntimeException('the cost changed'); $did[] = 'return added, dated '.CarbonImmutable::parse($r->created_at, 'UTC')->setTimezone('Europe/London');
        }
        foreach ($d['Open deliveries'] as $x) {
            $k = $key($id, 'delivery'.$x['Old ID']); if ($n('ra_phone_batches')->where('request_key', $k)->exists()) { $did[] = 'delivery already there'; continue; }
            if ((int) $x['Quantity entered'] !== 0) throw new RuntimeException('this delivery is not empty');
            $sup = $n('ra_po_suppliers')->where('name', PhoneTrade::clean($x['Supplier'], 160))->pluck('id'); if ($sup->count() !== 1) throw new RuntimeException('supplier matches '.$sup->count());
            DB::table('ra_phone_batches')->insert(['ra_shop_id' => $id, 'ra_branch_id' => $branch, 'ra_po_supplier_id' => $sup[0], 'reference' => 'Old delivery '.$x['Old ID'], 'received_on' => substr($x['Date'], 0, 10), 'note' => $x['Note'] ?: null, 'expected_count' => (int) $x['Quantity expected'],
                'finished' => false, 'unit_count' => 0, 'cost_pence' => 0, 'request_key' => $k, 'request_hash' => hash('sha256', json_encode($x)), 'created_by' => $owner->id, 'created_at' => $at($x['Date']), 'updated_at' => $at($x['Date'])]);
            $did[] = 'open delivery added';
        }
        $units = fn () => $n('ra_serial_units'); $a = $d['after'];
        $cost = App\Services\Phones\PhoneStock::dress($id, App\Services\Phones\PhoneStock::query($id, [$branch])->get())->where('status', 'in_stock')->sum('cost');
        $c = $n('ra_customers')->where('name', PhoneTrade::clean($d['Returns'][0]['Customer'], 160))->pluck('id'); $acc = $c->count() === 1 ? Accounts::forCustomer($id, (int) $c[0]) : null;
        $left = (int) DB::table('ra_payments as y')->join('ra_sales as s', 's.id', '=', 'y.ra_sale_id')->where('s.ra_shop_id', $id)->whereIn('y.method', ['account', 'account_credit', 'trade_credit', 'credit'])->sum('y.amount_pence');
        $rows = ['Phones' => [$a['Phones'], $units()->count()], 'Phones in stock' => [$a['Phones in stock'], $units()->where('status', 'in_stock')->count()], 'Stock count' => [$a['Phones in stock'], (int) $n('ra_stocks')->sum('quantity')], 'Stock cost' => [$p($a['Stock cost']), (int) $cost],
            'Sales' => [$a['Sales'], $n('ra_sales')->where('status', 'completed')->count()], 'Sales total' => [$p($a['Sales total']), (int) $n('ra_sales')->sum('total_pence')],
            'Returns' => [$a['Returns'], $n('ra_phone_returns')->count()], 'Returns total' => [$p($a['Returns total']), (int) $n('ra_phone_returns')->sum('pence')],
            'Deliveries finished' => [21, $n('ra_phone_batches')->where('finished', 1)->count()], 'Deliveries open' => [1, $n('ra_phone_batches')->where('finished', 0)->count()],
            "Balance of that customer" => [$p($a['Balance of the customer on return 9']), $acc ? (Accounts::balances($id)[(int) $acc->id] ?? 0) : null]];
        $ok = !array_filter($rows, fn ($r) => (int) $r[0] !== $r[1]); $allOk = $allOk && $ok;
        echo "$label (shop $id): ".implode('; ', $did)."\n"; foreach ($rows as $w => [$old, $now]) echo "   $w: old $old, ours ".var_export($now, true).((int) $old === $now ? '' : '  DIFFERENT')."\n";
        echo '   Payments on account: '.json_encode(DB::table('ra_payments as y')->join('ra_sales as s', 's.id', '=', 'y.ra_sale_id')->where('s.ra_shop_id', $id)->groupBy('y.method')->selectRaw('y.method m, SUM(y.amount_pence) n')->pluck('n', 'm')).' old left to pay '.$p($a['Left to pay on sales'])."\n";
        $in = DB::table('ra_serial_units as u')->join('ra_unit_details as t', 't.ra_serial_unit_id', '=', 'u.id')->where('u.ra_shop_id', $id)->where('u.status', 'in_stock');
        $x1 = $d['Returns'][0]['IMEI']; echo '   Stock at purchase price only: '.(clone $in)->sum('t.purchase_pence').', extra costs on phones in stock: '.DB::table('ra_unit_costs')->where('ra_shop_id', $id)->whereNull('removed_at')->whereIn('ra_serial_unit_id', (clone $in)->pluck('u.id'))->sum('pence')
            .', returned phone: purchase '.(clone $in)->where('u.serial', $x1)->value('t.purchase_pence').' extras '.DB::table('ra_unit_costs')->where('ra_shop_id', $id)->whereNull('removed_at')->whereIn('ra_serial_unit_id', (clone $in)->where('u.serial', $x1)->pluck('u.id'))->sum('pence')."\n";
        foreach ($n('ra_phone_batches')->where('finished', 0)->get() as $b) echo "   open: $b->reference, $b->received_on, expected $b->expected_count, entered $b->unit_count\n";
        $new = (bool) preg_grep('/added/', $did);
        if ($keep && $ok && $new) { PhoneTrade::audit($id, $owner->id, 'test_copy.old_records_added', ['did' => count($did)]); DB::commit(); echo "   KEPT\n"; } else { DB::rollBack(); echo $new ? "   nothing kept\n" : "   nothing to do\n"; }
    } catch (Throwable $e) { DB::rollBack($level); $allOk = false; echo "$label: STOPPED, nothing kept: ".mb_substr(preg_replace('/\d{5,}/', '(number)', $e->getMessage()), 0, 200)."\n"; } finally { Carbon::setTestNow(); CarbonImmutable::setTestNow(); }
}
echo $allOk ? "ADD=ok\n" : "ADD=no\n";
