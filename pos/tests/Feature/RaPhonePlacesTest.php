<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Places, moves, open deliveries, bulk returns, stock list, reorder and activity. Made-up people and numbers. */
class RaPhonePlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private RaBranch $branch; private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other] = $this->shop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        config(['ra_phone_trade.shops' => $this->shop.','.$this->other->ra_shop_id, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "places-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "places-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(int $from, int $n, string $supplier = 'North Supply'): object
    {
        return PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Blue', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => '150', 'info' => '', 'tax' => ''], range($from, $from + $n - 1)),
            ['new_supplier' => $supplier, 'reference' => 'D1', 'received_on' => '2026-12-20', 'request_key' => (string) Str::uuid()]);
    }

    private function sell(int $n, int $customer, array $d = ['pay' => 'account']): int
    {
        $url = $this->actingAs($this->owner)->postJson('/pos/phones/sale', $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $customer ?: null, 'lines' => [['s' => $this->imei($n), 'p' => '150']], 'expect' => 15000 - 100 * (int) ($d['discount'] ?? 0)])->assertOk()->json('url');
        return (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH));
    }

    private function add(string $name, string $kind = 'customer', array $more = []): object
    {
        $this->actingAs($this->owner)->post('/pos/accounts/new', $more + ['name' => $name, 'kind' => $kind])->assertSessionHasNoErrors()->assertRedirect();
        return Accounts::find($this->shop, (int) DB::table('ra_trade_accounts')->max('id'));
    }

    private function pay(object $a, string $amount, string $way = 'in', array $more = [])
    {
        return $this->actingAs($this->owner)->post("/pos/accounts/$a->id/money", $more + ['direction' => $way, 'amount' => $amount, 'method' => 'bank', 'paid_on' => now()->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id]);
    }

    private function bal(object $a): int
    {
        $x = Accounts::find($this->shop, (int) $a->id);
        $lines = Accounts::lines($this->shop, $x);
        $b = Accounts::balance($this->shop, $x);
        $this->assertSame($b, $lines ? end($lines)[7] : 0, 'the statement ends on the balance');
        $this->assertSame($b, Accounts::balances($this->shop)[(int) $a->id] ?? 0, 'the list agrees');
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)), 'the trial balance balances');
        return $b;
    }

    private function have(string $like = 'iPhone 13'): int
    {
        $n = (int) DB::table('ra_stocks as s')->join('ra_products as p', 'p.id', '=', 's.ra_product_id')->where('s.ra_shop_id', $this->shop)->where('p.name', 'like', "%$like%")->sum('s.quantity');
        $this->assertSame($n, DB::table('ra_serial_units as u')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->where('u.ra_shop_id', $this->shop)->where('u.status', 'in_stock')->where('p.name', 'like', "%$like%")->count(), 'the count matches the IMEIs');
        return $n;
    }

    private function move(array $n, array $d)
    {
        return $this->actingAs($this->owner)->post('/pos/phones/move', $d + ['imeis' => implode("\n", array_map(fn ($i) => $this->imei($i), $n))]);
    }

    private function unit(int $n): object
    {
        return DB::table('ra_serial_units as u')->join('ra_unit_details as i', 'i.ra_serial_unit_id', '=', 'u.id')->join('ra_products as p', 'p.id', '=', 'u.ra_product_id')->where('u.ra_shop_id', $this->shop)->where('u.serial', $this->imei($n))->first(['u.*', 'i.technician_id', 'i.hold_note', 'i.extra_info', 'i.received_on', 'i.ra_po_supplier_id', 'i.ra_phone_batch_id', 'p.name']);
    }

    private function backFrom(array $n, array $d, int $expect)
    {
        return $this->actingAs($this->owner)->post('/pos/phones/returns/new/customer', $d + ['imeis' => implode(' ', array_map(fn ($i) => $this->imei($i), $n)), 'place' => 'in_stock', 'money' => 'cash', 'category' => 'unwanted', 'reason' => 'Not needed now', 'request_key' => (string) Str::uuid(), 'expect' => $expect]);
    }

    public function test_every_page_opens_for_the_shop_and_nobody_else(): void
    {
        $this->stock(1, 2); $this->move([1], ['to' => 'qc']);
        $s = (int) DB::table('ra_po_suppliers')->where('ra_shop_id', $this->shop)->value('id');
        $this->post('/pos/phones/returns/new/supplier', ['imeis' => $this->imei(2), 'supplier_id' => $s, 'returned_on' => '2026-12-21', 'request_key' => (string) Str::uuid(), 'expect' => 10000])->assertSessionHasNoErrors();
        $ret = (int) DB::table('ra_phone_returns')->value('id'); $del = (int) DB::table('ra_phone_batches')->value('id');
        $pages = ['/move', '/moves', '/returns', "/returns/$ret", '/returns/new/customer', '/returns/new/supplier', '/list', '/reorder', "/deliveries/$del", '?place=qc', '/items'];
        foreach (array_keys(\App\Services\Phones\PhoneReports::FORMS) as $f) array_push($pages, "/activity?form=$f&from=2026-12-01", "/activity?form=$f&from=2026-12-01&format=xlsx");
        foreach (['/moves?format=xlsx', '/returns?format=xlsx', '/list?format=buyers', '/list?format=full&by[]=grade&by[]=model', '/reorder?format=xlsx'] as $p) $pages[] = $p;
        $cash = $this->person('cash', 'cashier', $this->shop);
        foreach ($pages as $p) {
            $this->actingAs($this->owner)->get('/pos/phones'.$p)->assertOk();
            $this->actingAs($cash)->get('/pos/phones'.$p)->assertForbidden();
        }
        foreach (["/returns/$ret", "/deliveries/$del"] as $p) $this->actingAs($this->other)->get('/pos/phones'.$p)->assertNotFound();
        $this->actingAs($this->other)->get('/pos/phones/moves')->assertOk()->assertDontSee($this->imei(1));
        $this->actingAs($this->other)->post('/pos/phones/move', ['imeis' => $this->imei(1), 'to' => 'in_stock'])->assertSessionHasErrors('imeis');
        foreach (["/deliveries/$del" => ['received_on' => '2026-12-01'], "/deliveries/$del/state" => ['finished' => 0], "/deliveries/$del/cost" => ['cost' => '5', 'what' => 'x', 'request_key' => (string) Str::uuid()]] as $p => $d) $this->post('/pos/phones'.$p, $d)->assertNotFound();
        $this->post('/pos/phones/returns/new/supplier', ['imeis' => $this->imei(1), 'supplier_id' => $s, 'returned_on' => '2026-12-21', 'request_key' => (string) Str::uuid(), 'expect' => 10000])->assertSessionHasErrors();
        config(['ra_phone_trade.shops' => '0']);
        foreach ($pages as $p) $this->actingAs($this->owner)->get('/pos/phones'.$p)->assertNotFound();
    }

    public function test_only_phones_in_stock_can_be_sold(): void
    {
        $this->stock(1, 4);
        $this->assertSame(4, $this->have());
        $this->move([1, 2], ['to' => 'technician', 'technician_id' => $this->owner->id, 'cost' => '25', 'what' => 'Screen', 'note' => 'Cracked'])->assertSessionHasNoErrors()->assertSessionHas('message', '2 phones moved to Technician.');
        $this->assertSame(2, $this->have()); $this->assertSame((int) $this->owner->id, (int) $this->unit(1)->technician_id);
        $this->move([3], ['to' => 'held', 'note' => 'For Sam'])->assertSessionHasNoErrors();
        $find = fn ($n) => $this->postJson('/pos/phones/sale/find', ['q' => $this->imei($n), 'branch_id' => $this->branch->id])->assertOk()->json('bad.0');
        $this->assertStringContainsString('On hold (For Sam)', $find(3)); $this->assertStringContainsString('Technician', $find(1));
        $c = $this->add('Buyer');
        $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'card', 'lines' => [['s' => $this->imei(3), 'p' => '1']], 'expect' => 100])->assertStatus(422);
        $this->get('/pos/phones?place=technician')->assertSee($this->imei(1))->assertDontSee($this->imei(4));
        $this->get('/pos/phones?f[place]=hold')->assertSee($this->imei(3))->assertDontSee($this->imei(4));
        // Pass QC, regrade, note and put back on sale in one scan.
        $this->move([1], ['to' => 'in_stock', 'grade' => 'B', 'result' => 'Passed', 'info' => 'New screen'])->assertSessionHasNoErrors();
        $u = $this->unit(1);
        $this->assertSame(['in_stock', 'New screen', null], [$u->status, $u->extra_info, $u->technician_id]);
        $this->assertStringEndsWith(' B', $u->name);
        $this->assertSame(2, $this->have());
        $this->move([4], ['colour' => 'Red'])->assertSessionHas('message', '1 phone changed.');
        $this->assertSame(2, $this->have()); $this->assertSame(1, $this->have('Red'));
        $this->move([1], ['to' => 'in_stock'])->assertSessionHas('message', 'They were already there. Nothing changed.');
        $this->move([1, 99], ['to' => 'qc'])->assertSessionHasErrors('imeis');
        $this->move([1], [])->assertSessionHasErrors('to');
        $this->assertSame('in_stock', $this->unit(1)->status);
        $this->get('/pos/phones/find?q='.$this->imei(1))->assertOk()->assertSee('Moved')->assertSee('Technician to Stock')->assertSee('Grade or colour changed');
        $this->get('/pos/phones/moves?to=technician')->assertSee('Stock to Technician: 2');
        $sale = $this->sell(1, (int) $c->ra_customer_id);
        $this->assertSame('sold', $this->unit(1)->status);
        $this->move([1], ['to' => 'qc'])->assertSessionHasErrors('imeis');
    }

    public function test_a_delivery_in_several_goes_moved_to_another_supplier(): void
    {
        $row = fn ($n) => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Blue', 'imei' => $this->imei($n), 'purchase' => '100', 'sale' => '150', 'info' => '', 'tax' => ''];
        $save = fn (array $n, array $d) => PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, array_map($row, $n), $d);
        $b = $save([1, 2], ['new_supplier' => 'North Supply', 'reference' => 'D1', 'received_on' => '2026-12-20', 'expected' => 4, 'place' => 'unprocessed', 'request_key' => (string) Str::uuid()]);
        $this->assertSame([4, 0], [(int) $b->expected_count, (int) $b->finished]);
        $this->assertSame('unprocessed', $this->unit(1)->status); $this->assertSame(0, $this->have());
        $this->actingAs($this->owner)->get("/pos/phones/add?delivery=$b->id")->assertOk()->assertSee('2 of 4 entered so far');
        $page = $this->post('/pos/phones/add/check', ['how' => 'type', 'branch_id' => $this->branch->id, 'received_on' => '2026-12-20', 'delivery_id' => $b->id, 'imeis' => $this->imei(3), 'same' => ['make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A', 'colour' => 'Blue', 'purchase' => '100', 'sale' => '150']])->assertOk()->assertSee('1 ready');
        preg_match('/name="key" value="([^"]+)"/', $page->getContent(), $m);
        $form = ['key' => $m[1], 'branch_id' => $this->branch->id, 'received_on' => '2026-12-20', 'delivery_id' => $b->id];
        $this->post('/pos/phones/add', $form)->assertSessionHasNoErrors()->assertRedirect("/pos/phones/deliveries/$b->id");
        $this->post('/pos/phones/add', $form)->assertRedirect("/pos/phones/deliveries/$b->id");
        $now = DB::table('ra_phone_batches')->find($b->id);
        $this->assertSame([3, 30000, 0], [(int) $now->unit_count, (int) $now->cost_pence, (int) $now->finished]);
        Accounts::sync($this->shop); $s = Accounts::query($this->shop)->where('s.name', 'North Supply')->first();
        $this->assertSame(-30000, $this->bal($s));
        $save([4], ['delivery_id' => $b->id, 'received_on' => '2026-12-20', 'request_key' => (string) Str::uuid()]);
        $this->assertSame(1, (int) DB::table('ra_phone_batches')->where('id', $b->id)->value('finished'));
        $this->get("/pos/phones/add?delivery=$b->id")->assertRedirect("/pos/phones/deliveries/$b->id");
        $this->post("/pos/phones/deliveries/$b->id/state", ['finished' => 0])->assertSessionHasNoErrors();
        // £10.01 of courier over four phones, to the penny, once.
        $key = (string) Str::uuid();
        foreach ([1, 2] as $x) $this->post("/pos/phones/deliveries/$b->id/cost", ['cost' => '10.01', 'what' => 'Courier', 'request_key' => $key])->assertSessionHasNoErrors();
        $this->assertSame([251, 250, 250, 250], DB::table('ra_unit_costs')->orderBy('id')->pluck('pence')->map(fn ($v) => (int) $v)->all());
        $this->get("/pos/phones/deliveries/$b->id")->assertSee('£102.50');
        // Another supplier and date: both balances follow.
        $this->post("/pos/phones/deliveries/$b->id", ['new_supplier' => 'South Supply', 'received_on' => '2026-12-18', 'reference' => 'D2', 'expected' => 4])->assertSessionHasNoErrors();
        Accounts::sync($this->shop); $t = Accounts::query($this->shop)->where('s.name', 'South Supply')->first();
        $this->assertSame([0, -40000], [$this->bal($s), $this->bal($t)]);
        $this->assertSame('2026-12-18', substr($this->unit(1)->received_on, 0, 10));
        // Send one back: the supplier is owed less, and then the supplier can't be swapped.
        $go = ['imeis' => $this->imei(1), 'supplier_id' => $t->ra_po_supplier_id, 'returned_on' => '2026-12-21', 'request_key' => (string) Str::uuid(), 'expect' => 10000];
        $this->post('/pos/phones/returns/new/supplier/check', ['supplier_id' => $s->ra_po_supplier_id] + $go)->assertOk()->assertSee('It came from South Supply.');
        $this->post('/pos/phones/returns/new/supplier/check', $go)->assertOk()->assertSee('1 ready');
        foreach ([1, 2] as $x) $this->post('/pos/phones/returns/new/supplier', $go)->assertSessionHasNoErrors()->assertRedirect('/pos/phones/returns/'.DB::table('ra_phone_returns')->where('ra_shop_id', $this->shop)->value('id'));
        $this->post('/pos/phones/returns/new/supplier', ['imeis' => $this->imei(2)] + $go)->assertSessionHasErrors('imeis');
        $this->assertSame(-30000, $this->bal($t)); $this->assertSame('returned_to_supplier', $this->unit(1)->status);
        $this->post("/pos/phones/deliveries/$b->id", ['new_supplier' => 'East Supply', 'received_on' => '2026-12-18', 'reference' => 'D2'])->assertSessionHasErrors('supplier_id');
        $this->move([2], ['to' => 'in_stock']); $this->assertSame(3, $this->have());
        $this->post('/pos/phones/returns/new/supplier', ['imeis' => $this->imei(2), 'each' => '80', 'expect' => 8000, 'request_key' => (string) Str::uuid()] + $go)->assertSessionHasNoErrors();
        $this->assertSame(2, $this->have()); $this->assertSame(-22000, $this->bal($t));
        // The same phone can come back in later.
        $save([1], ['supplier_id' => $t->ra_po_supplier_id, 'received_on' => '2026-12-22', 'request_key' => (string) Str::uuid()]);
        $this->assertSame(3, $this->have());
    }

    public function test_a_box_of_phones_back_from_customers(): void
    {
        $this->stock(1, 6);
        $a = $this->add('Buyer Ltd'); $c = (int) $a->ra_customer_id;
        $owed = $this->sell(1, $c); $this->sell(2, $c);
        $cash = $this->sell(3, $c, ['pay' => 'cash', 'cash' => '150']);
        $card = $this->sell(4, $c, ['pay' => 'card', 'discount' => '10']);
        $session = DB::table('ra_cash_sessions')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'opened_by' => $this->owner->id, 'opened_at' => now()->subHour(), 'opening_pence' => 50000, 'status' => 'open', 'ledger_version' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $till = fn () => \App\Support\RaRetailCashLedger::summary(DB::table('ra_cash_sessions')->find($session))['expected_pence'];
        $start = $till();
        $this->assertSame(30000, $this->bal($a)); $this->assertSame(2, $this->have());
        $this->post('/pos/phones/returns/new/customer/check', ['imeis' => $this->imei(1).' '.$this->imei(5).' 123', 'place' => 'qc', 'money' => 'account', 'category' => 'faulty', 'reason' => 'Faulty box'])->assertOk()->assertSee('1 ready')->assertSee('It is still in your stock.')->assertSee('You never had this IMEI.');
        // One phone not paid for yet, one paid in cash, kept on the account: the cash one pays for the other open sale.
        $form = ['money' => 'account', 'request_key' => (string) Str::uuid()];
        $this->backFrom([1, 3], $form, 29999)->assertSessionHasErrors('imeis');
        $this->assertSame(0, DB::table('ra_sale_returns')->count());
        $this->backFrom([1, 3], $form, 30000)->assertSessionHasNoErrors();
        $this->backFrom([1, 3], $form, 30000)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_phone_returns')->count()); $this->assertSame(2, DB::table('ra_sale_returns')->count());
        $this->assertSame(0, $this->bal($a)); $this->assertSame($start, $till()); $this->assertSame(4, $this->have());
        // To QC with the money back by card: the price is what they paid after the discount.
        $this->backFrom([4], ['place' => 'qc', 'money' => 'card', 'category' => 'faulty'], 15000)->assertRedirect()->assertSessionHasErrors('imeis');
        $paid = (int) DB::table('ra_sale_lines')->where('ra_sale_id', $card)->value('line_pence');
        $this->backFrom([4], ['place' => 'qc', 'money' => 'card', 'category' => 'faulty'], $paid)->assertSessionHasNoErrors();
        $this->assertSame('qc', $this->unit(4)->status); $this->assertSame(4, $this->have());
        $this->assertSame([$paid, 'completed'], [(int) DB::table('ra_sale_refunds')->where('ra_sale_id', $card)->value('amount_pence'), DB::table('ra_sale_refunds')->where('ra_sale_id', $card)->value('status')]);
        $this->backFrom([4], [], $paid)->assertSessionHasErrors('imeis');
        $this->move([4], ['to' => 'in_stock', 'result' => 'Passed'])->assertSessionHasNoErrors();
        $again = $this->sell(4, $c); $this->assertSame(15000, $this->bal($a));
        // Cash out of the till for a paid sale.
        $this->assertSame('completed', DB::table('ra_sales')->where('id', $cash)->value('status'));
        $walk = (int) preg_replace('/\D+/', '', $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'cash', 'cash' => '150', 'lines' => [['s' => $this->imei(5), 'p' => '150']], 'expect' => 15000])->assertOk()->json('url'));
        $now = $till();
        $this->backFrom([5], ['money' => 'account'], 15000)->assertSessionHasErrors('money');
        $this->backFrom([5], [], 15000)->assertSessionHasNoErrors();
        $this->assertSame($now - 15000, $till());
        $r = \App\Services\Phones\PhoneReports::activity($this->shop, [(int) $this->branch->id], 'days', now('Europe/London')->toDateString(), now('Europe/London')->toDateString())['rows'][0];
        $this->assertSame(['6', 90000 - (15000 - $paid)], [$r[1], $r[2]]);
        $this->assertSame(45000 + $paid, $r[3]);
        $this->assertSame((int) DB::table('ra_payments')->sum('amount_pence') - (int) DB::table('ra_sale_refunds')->sum('amount_pence'), $r[6]); $this->assertGreaterThan(0, $r[6]);
        $this->assertSame(10000, $r[7], 'two phones really sold, £50 profit each');
        foreach (['imeis' => 6, 'sales' => 6, 'returns' => 4, 'types' => 2] as $f => $n) $this->assertCount($n, \App\Services\Phones\PhoneReports::activity($this->shop, [(int) $this->branch->id], $f, now('Europe/London')->toDateString(), now('Europe/London')->toDateString())['rows'], $f);
    }

    public function test_stock_list_and_reorder(): void
    {
        $this->stock(1, 4); $this->move([1], ['to' => 'held']); $this->move([2], ['colour' => 'Red']);
        $k = \App\Services\Phones\PhoneReports::kinds($this->shop, [(int) $this->branch->id], 'own');
        $this->assertSame([4, 3], [$k->sum('have'), $k->sum('ready')]);
        $t = \App\Services\Phones\PhoneReports::tree($k, ['make', 'colour']);
        $this->assertSame(['Apple', ['Blue', 'Red'], 15000], [$t[0]['name'], array_column($t[0]['in'], 'name'), $t[0]['low']]);
        $this->get('/pos/phones/list')->assertOk()->assertSee('4 phones, 3 ready to sell');
        $this->sell(3, 0, ['pay' => 'card']);
        $r = \App\Services\Phones\PhoneReports::reorder($this->shop, [(int) $this->branch->id], now()->subDays(5)->toDateString(), now()->addDay()->toDateString(), 'blue');
        $this->assertSame([2, 1, 10000], [$r[0]->stock, $r[0]->sold, $r[0]->last]);
        $this->post('/pos/phones/reorder', ['branch_id' => $this->branch->id, 'pick' => [$r[0]->id], 'qty' => [$r[0]->id => 7], 'cost' => [$r[0]->id => '95.50']])->assertSessionHasErrors('supplier_id');
        $this->post('/pos/phones/reorder', ['branch_id' => $this->branch->id, 'new_supplier' => 'North Supply', 'pick' => [$r[0]->id], 'qty' => [$r[0]->id => 7], 'cost' => [$r[0]->id => '95.50']])->assertSessionHasNoErrors()->assertRedirect();
        $l = DB::table('ra_purchase_order_lines')->first();
        $this->assertSame([7, 9550, 1], [(int) $l->quantity, (int) $l->unit_cost_pence, DB::table('ra_po_suppliers')->where('ra_shop_id', $this->shop)->count()]);
        $theirs = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->other->ra_shop_id, 'name' => 'Theirs', 'sku' => 'T1', 'category' => 'Devices', 'price_pence' => 1, 'cost_pence' => 0, 'vat_bps' => 0, 'serialized' => 1, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->post('/pos/phones/reorder', ['branch_id' => $this->branch->id, 'new_supplier' => 'North Supply', 'pick' => [$theirs], 'qty' => [$theirs => 1], 'cost' => [$theirs => '1']])->assertStatus(422);
    }
}
