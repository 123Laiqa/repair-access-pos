<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneChecks, PhoneLevels, PhoneMenu, PhoneNames, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Schema};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Own names and places, stock against orders, trade prices, roles, supplier refunds, order papers, charts and the smaller switches. Made-up people and numbers. */
class RaPhoneMoreTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "more-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "more-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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

    private function read(string $pdf): string
    {
        $out = '';
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
        foreach ($m[1] as $x) $out .= str_starts_with($x, "\xFF\xD8") ? '[picture]' : stripslashes((string) @gzuncompress($x));
        return mb_convert_encoding($out, 'UTF-8', 'Windows-1252');
    }

    private function manager(string $n): User
    {
        $m = $this->person($n, 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $m->id, 'created_at' => now(), 'updated_at' => now()]);
        return $m;
    }

    private function rules(array $some): void
    {
        PhoneRules::put($this->shop, (int) $this->owner->id, $some);
    }

    private function price(int $n): int
    {
        return $this->actingAs($this->owner)->postJson('/pos/phones/sale/find', ['branch_id' => $this->branch->id, 'q' => $this->imei($n)])->assertOk()->json('rows.0.p');
    }

    public function test_every_new_page_opens_for_the_shop_and_nobody_else(): void
    {
        $this->stock(1, 2);
        $this->actingAs($this->owner);
        foreach (['levels', 'levels?show=low', 'other-items', 'other-items?count=minus', 'names?of=place', 'user-activity', 'new', 'moves?view=day', 'moves?view=model', 'prices', 'list?price=trade', 'settings'] as $u) $this->get("/pos/phones/$u")->assertOk();
        config(['ra_phone_trade.shops' => (string) $this->other->ra_shop_id]);
        foreach (['levels', 'other-items', 'user-activity', 'new'] as $u) $this->get("/pos/phones/$u")->assertNotFound();
        $this->post('/pos/phones/names', ['of' => 'make', 'name' => 'Nokia'])->assertNotFound();
        config(['ra_phone_trade.shops' => $this->shop.','.$this->other->ra_shop_id]);
        $this->actingAs($this->person('till', 'cashier', $this->shop))->get('/pos/phones/levels')->assertForbidden();
    }

    public function test_own_places_hold_phones_and_say_if_they_can_be_sold(): void
    {
        $this->stock(1, 3);
        $this->actingAs($this->owner);
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'Upstairs', 'sells' => '1'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'Back room', 'sells' => '0'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'stock'])->assertSessionHasErrors('name');
        $to = array_flip(PhoneNames::places($this->shop));
        $this->get('/pos/phones/move')->assertOk()->assertSee('Upstairs')->assertSee('Back room');
        $this->post('/pos/phones/move', ['imeis' => $this->imei(1), 'to' => $to['Upstairs']])->assertSessionHasNoErrors()->assertSessionHas('message', '1 phone moved to Upstairs.');
        $this->post('/pos/phones/move', ['imeis' => $this->imei(2), 'to' => $to['Back room']])->assertSessionHasNoErrors();
        $qty = fn () => (int) DB::table('ra_stocks')->where('ra_shop_id', $this->shop)->sum('quantity');
        $this->assertSame(2, $qty(), 'a phone upstairs can still be sold, one in the back room can not');
        $this->assertSame([], PhoneChecks::counts($this->shop, [(int) $this->branch->id]));
        $this->get('/pos/phones?f[place]=Upstairs')->assertOk()->assertSee($this->imei(1))->assertDontSee($this->imei(2));
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'Upstairs', 'do' => 'off'])->assertSessionHasErrors('name');
        // Sold from upstairs and brought back: it is in Stock, not upstairs.
        $c = $this->add('Harbour Mobiles');
        $this->sell(1, (int) $c->ra_customer_id, ['pay' => 'cash']);
        $this->post('/pos/phones/move', ['imeis' => $this->imei(2), 'to' => 'in_stock'])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('ra_unit_details as i')->join('ra_serial_units as u', 'u.id', '=', 'i.ra_serial_unit_id')->where('u.serial', $this->imei(2))->value('i.spot'));
        $this->post('/pos/phones/move', ['imeis' => $this->imei(2), 'to' => 'in_stock'])->assertSessionHas('message', 'They were already there. Nothing changed.');
        $this->assertSame(2, $qty());
        $this->get('/pos/phones/moves?to='.$to['Back room'])->assertOk()->assertSee($this->imei(2));
        $this->get('/pos/phones/moves?view=model&format=csv')->assertOk();
        $this->post('/pos/phones/names', ['of' => 'place', 'name' => 'Upstairs', 'do' => 'off'])->assertSessionHasNoErrors();
        $this->assertSame(['Back room'], array_values(PhoneNames::places($this->shop)));
        $this->post('/pos/phones/move', ['imeis' => $this->imei(2), 'to' => $to['Upstairs']])->assertSessionHasErrors('to');
        // Another shop's place is not a place here.
        $this->actingAs($this->other)->post('/pos/phones/move', ['imeis' => $this->imei(2), 'to' => $to['Back room']])->assertSessionHasErrors('to');
    }

    public function test_own_makes_models_and_grades_are_offered_until_switched_off(): void
    {
        $this->stock(1, 1);
        $this->actingAs($this->owner)->post('/pos/phones/names', ['of' => 'grade', 'name' => 'Like new'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/names', ['of' => 'model', 'name' => 'Fold 9'])->assertSessionHasErrors('make');
        $this->post('/pos/phones/names', ['of' => 'model', 'name' => 'Fold 9', 'make' => 'Samsung'])->assertSessionHasNoErrors();
        $this->get('/pos/phones/names?of=model')->assertOk()->assertSee('Fold 9')->assertSee('iPhone 13');
        $this->get('/pos/phones/add')->assertOk()->assertSee('Like new')->assertSee('Fold 9');
        $this->post('/pos/phones/names', ['of' => 'grade', 'name' => 'Like new', 'do' => 'off'])->assertSessionHasNoErrors();
        $this->get('/pos/phones/names?of=grade')->assertOk()->assertSee('Like new');
        $this->get('/pos/phones/add')->assertOk()->assertDontSee('Like new');
        $this->assertSame(0, DB::table('ra_phone_names')->where('ra_shop_id', $this->other->ra_shop_id)->count());
    }

    public function test_stock_against_orders_and_the_lowest_number_to_keep(): void
    {
        $this->stock(1, 3);
        $c = $this->add('Harbour Mobiles');
        $product = (int) DB::table('ra_serial_units')->where('serial', $this->imei(1))->value('ra_product_id');
        $this->post('/pos/phones/orders/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $c->ra_customer_id, 'ordered_on' => now()->toDateString(), 'lines' => [['i' => $product, 'q' => 2, 'p' => '100']]])->assertSessionHasNoErrors();
        $x = fn () => PhoneLevels::models($this->shop, [(int) $this->branch->id])->firstWhere('model', 'iPhone 13');
        $this->assertSame([3, 2, 1, false], [$x()['available'], $x()['committed'], $x()['final'], $x()['is_low']]);
        $this->get('/pos/phones/dashboard')->assertOk()->assertDontSee('Low models');
        $this->postJson('/pos/phones/levels', ['kind' => $x()['kind'], 'low' => 1])->assertOk();
        $this->assertTrue($x()['is_low']);
        $this->get('/pos/phones/dashboard')->assertOk()->assertSee('Low models');
        $this->get('/pos/phones/levels?show=low')->assertOk()->assertSee('iPhone 13');
        $this->rules(['low_alert' => 'no']);
        $this->get('/pos/phones/dashboard')->assertOk()->assertDontSee('Low models');
        $this->postJson('/pos/phones/levels', ['kind' => $x()['kind'], 'low' => ''])->assertOk();
        $this->assertFalse($x()['is_low']);
        $this->actingAs($this->other)->postJson('/pos/phones/levels', ['kind' => $x()['kind'], 'low' => 5])->assertNotFound();
    }

    public function test_a_trade_price_for_a_kind_of_phone_is_used_when_the_shop_wants_it(): void
    {
        $this->stock(1, 2);
        $was = $this->price(1);
        $kind = app(\App\Http\Controllers\RaPhoneDeskController::class)->kinds($this->shop, [(int) $this->branch->id])->keys()[0];
        $this->postJson('/pos/phones/trade-price', ['key' => $kind, 'price' => '88.50'])->assertOk()->assertJson(['price' => '88.50']);
        $this->assertSame($was, $this->price(1), 'nothing changes until the setting is on');
        $this->rules(['sale_price' => 'trade']);
        $this->assertSame(8850, $this->price(1));
        $this->get('/pos/phones/list?price=trade')->assertOk()->assertSee('£88.50');
        $this->postJson('/pos/phones/trade-price', ['key' => $kind, 'price' => ''])->assertOk();
        $this->assertSame($was, $this->price(1));
    }

    public function test_roles_give_a_manager_their_ticks(): void
    {
        $m = $this->manager('mia');
        $all = array_fill_keys(array_keys(PhoneRules::TICKS), 1);
        $form = ['note' => 'no', 'place' => 'in_stock', 'return_place' => 'in_stock', 'pay' => 'cash', 'menu' => 'trade', 'below_cost' => 'yes', 'sale_type' => 'Wholesale', 'visit_days' => 30];
        $this->actingAs($this->owner)->get('/pos/phones/settings')->assertOk()->assertSee('Quality control')->assertSee('Upstairs')->assertSee('Sales person');
        $this->post('/pos/phones/settings', $form + ['role' => [['name' => 'Tester', 'may' => ['move' => 1, 'checks' => 1]], ['name' => 'Seller', 'may' => ['sell' => 1]]], 'role_of' => [$m->id => '0'], 'may' => [$m->id => $all]])->assertSessionHasNoErrors();
        $this->actingAs($m)->get('/pos/phones/move')->assertOk();
        foreach (['sale', 'add', 'trade-in', 'repairs', 'orders', 'prices', 'user-activity', 'drafts'] as $u) $this->get("/pos/phones/$u")->assertForbidden();
        $words = collect(PhoneMenu::groups($m))->pluck('items')->flatten(1)->pluck('words')->all();
        $this->assertContains('Move, with cost or info', $words); $this->assertNotContains('Bulk sale', $words);
        // Own ticks again.
        $this->actingAs($this->owner)->post('/pos/phones/settings', $form + ['role' => [['name' => 'Tester', 'may' => []]], 'role_of' => [$m->id => ''], 'may' => [$m->id => $all]])->assertSessionHasNoErrors();
        $this->actingAs($m->fresh())->get('/pos/phones/sale')->assertOk();
        // The owner is never held back.
        $this->actingAs($this->owner)->get('/pos/phones/sale')->assertOk();
    }

    public function test_an_account_is_deleted_only_when_settled_and_comes_back_with_money_on_it(): void
    {
        $this->stock(1, 2);
        $c = $this->add('Harbour Mobiles');
        $sale = $this->sell(1, (int) $c->ra_customer_id);
        $this->post("/pos/accounts/$c->id/remove")->assertSessionHasErrors('account');
        $due = Accounts::balance($this->shop, $c);
        $this->post("/pos/accounts/$c->id/money", ['direction' => 'in', 'amount' => number_format($due / 100, 2, '.', ''), 'method' => 'bank', 'paid_on' => now()->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $this->post("/pos/accounts/$c->id/remove")->assertSessionHasNoErrors()->assertRedirect('/pos/accounts');
        $this->get('/pos/accounts')->assertOk()->assertDontSee('Harbour Mobiles');
        $this->get('/pos/accounts?show=off')->assertOk()->assertSee('Harbour Mobiles');
        $this->get('/pos/phones/sale')->assertOk()->assertDontSee('Harbour Mobiles');
        $this->assertDatabaseHas('ra_sales', ['id' => $sale, 'ra_customer_id' => $c->ra_customer_id]);
        $this->sell(2, (int) $c->ra_customer_id);
        $this->get('/pos/accounts?show=owe_us')->assertOk()->assertSee('Harbour Mobiles');
        $this->actingAs($this->other)->post("/pos/accounts/$c->id/remove")->assertNotFound();
        $m = $this->manager('sam');
        DB::table('ra_phone_people')->insert(['user_id' => $m->id, 'ra_shop_id' => $this->shop, 'off' => '["delete"]', 'updated_by' => $this->owner->id, 'updated_at' => now()]);
        $this->actingAs($m)->post("/pos/accounts/$c->id/remove")->assertForbidden();
    }

    public function test_a_supplier_can_refund_with_something_off_or_added(): void
    {
        $this->stock(1, 3);
        $a = Accounts::query($this->shop)->get()->first() ?? tap(Accounts::sync($this->shop)) ?: null;
        Accounts::sync($this->shop);
        $a = Accounts::query($this->shop)->whereNotNull('a.ra_po_supplier_id')->first();
        $before = Accounts::balance($this->shop, $a);
        $cost = (int) DB::table('ra_unit_details')->max('purchase_pence');
        $d = ['supplier_id' => $a->ra_po_supplier_id, 'returned_on' => now('Europe/London')->toDateString(), 'expect' => $cost, 'less' => '5', 'plus' => '2'];
        $this->actingAs($this->owner)->get('/pos/phones/returns/new/supplier')->assertOk()->assertSee('They take off');
        $this->post('/pos/phones/returns/new/supplier/check', $d + ['imeis' => $this->imei(1)])->assertOk()->assertSee('They take off £5.');
        $key = (string) Str::uuid();
        foreach ([1, 2] as $twice) $this->post('/pos/phones/returns/new/supplier', $d + ['imeis' => $this->imei(1), 'way' => 'cash', 'request_key' => $key])->assertSessionHasNoErrors();
        $t = DB::table('ra_phone_returns')->first();
        $this->assertSame([$cost - 300, 500, 200, 'cash'], [(int) $t->pence, (int) $t->less_pence, (int) $t->plus_pence, $t->money]);
        $this->assertSame(1, DB::table('ra_account_money')->where('direction', 'in')->where('pence', $cost - 300)->where('method', 'cash')->count());
        $this->assertSame($before, Accounts::balance($this->shop, $a), 'refunded in cash, so what is owed stays the same');
        $this->get("/pos/phones/returns/$t->id")->assertOk()->assertSee('Refunded in cash')->assertSee('Taken off: £5.00.');
        $this->get("/pos/phones/returns/$t->id/pdf")->assertOk();
        // Taken off what is owed instead.
        $this->post('/pos/phones/returns/new/supplier', $d + ['imeis' => $this->imei(2), 'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->assertSame($before + $cost - 300, Accounts::balance($this->shop, $a));
        $this->post('/pos/phones/returns/new/supplier', ['less' => '9999'] + $d + ['imeis' => $this->imei(3), 'request_key' => (string) Str::uuid()])->assertSessionHasErrors('less');
        $this->assertSame(1, DB::table('ra_serial_units')->where('serial', $this->imei(3))->where('status', 'in_stock')->count());
    }

    public function test_a_trade_in_with_something_off_and_paid_two_ways(): void
    {
        $row = fn (int $n, string $give) => ['imei' => $this->imei($n), 'type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 12', 'capacity' => '64GB', 'grade' => 'B', 'colour' => 'Black', 'purchase' => $give, 'sale' => '200'];
        $d = fn (array $x) => $x + ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer' => 'Robin Test', 'declared' => '1', 'then' => 'pay', 'rows' => [$row(1, '100'), $row(2, '50')], 'less' => '15'];
        $this->actingAs($this->owner)->get('/pos/phones/trade-in')->assertOk()->assertSee('Take off what you give');
        $this->post('/pos/phones/trade-in', $d(['less' => '150']))->assertSessionHasErrors('less');
        $this->post('/pos/phones/trade-in', $d(['method' => 'split', 'split' => ['cash' => '100', 'bank' => '40']]))->assertSessionHasErrors('method');
        $this->assertSame(0, DB::table('ra_phone_batches')->count(), 'nothing is saved when the money is wrong');
        $this->post('/pos/phones/trade-in', $d(['method' => 'split', 'split' => ['cash' => '60', 'card' => '', 'bank' => '40']]))->assertSessionHasNoErrors();
        $this->assertSame([9000, 4500], DB::table('ra_unit_details')->orderBy('ra_serial_unit_id')->pluck('purchase_pence')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(['cash' => 6000, 'bank' => 4000], DB::table('ra_account_money')->where('direction', 'out')->orderBy('id')->pluck('pence', 'method')->map(fn ($p) => (int) $p)->all());
        $this->assertSame(-3500, Accounts::balance($this->shop, Accounts::query($this->shop)->whereNotNull('a.ra_customer_id')->first()));
    }

    public function test_the_paper_for_a_supplier_has_its_own_date_vat_discount_and_currency(): void
    {
        $this->stock(1, 1);
        $product = (int) DB::table('ra_serial_units')->value('ra_product_id'); $supplier = (int) DB::table('ra_po_suppliers')->value('id');
        $this->actingAs($this->owner)->post('/pos/phones/reorder', ['branch_id' => $this->branch->id, 'supplier_id' => $supplier, 'pick' => [$product], 'qty' => [$product => 2], 'cost' => [$product => '100']])->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_purchase_orders')->value('id');
        $this->get("/pos/purchase-orders/$id")->assertOk()->assertSee('Date, VAT and discount');
        $this->get("/pos/phones/order/$id/paper")->assertOk()->assertSee('£200.00');
        $this->post("/pos/phones/order/$id/paper", ['vat' => 'none', 'discount' => '201'])->assertSessionHasErrors('discount');
        $this->post("/pos/phones/order/$id/paper", ['type' => 'Phones', 'ordered_on' => '2026-12-01', 'discount' => '20', 'vat' => 'added', 'delivery_note' => 'Ring the side door'])->assertSessionHasNoErrors();
        $text = $this->read((string) $this->get("/pos/phones/order/$id/pdf")->assertOk()->getContent());
        foreach (['Type: Phones', '01 Dec 2026', 'Delivery: Ring the side door', 'Discount', '216.00'] as $w) $this->assertStringContainsString($w, $text);
        $this->post("/pos/phones/order/$id/paper", ['vat' => 'none', 'currency' => 'USD', 'rate' => '1.25'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('250.00', $this->read((string) $this->get("/pos/phones/order/$id/pdf")->assertOk()->getContent()));
        $this->actingAs($this->other)->get("/pos/phones/order/$id/paper")->assertNotFound();
    }

    public function test_the_smaller_switches(): void
    {
        $this->stock(1, 3);
        $c = $this->add('Harbour Mobiles');
        $this->sell(1, (int) $c->ra_customer_id, ['pay' => 'cash']);
        $this->get('/pos/phones')->assertOk()->assertDontSee('target="_blank" rel="noopener" >'.$this->imei(2), false);
        $this->get('/pos/accounts/dashboard')->assertOk()->assertSee('<polyline', false)->assertSee('Money in by type');
        $x = $this->get('/pos/phones/activity?form=types')->assertOk()->assertSee('Send by WhatsApp');
        $this->assertStringContainsString('https://wa.me/?text='.rawurlencode('Trade one'), $x->getContent());
        $this->rules(['chart' => 'none', 'share_chart' => 'none', 'after' => 'clear', 'detail' => 'new', 'tree' => 'all']);
        $this->get('/pos/accounts/dashboard')->assertOk()->assertDontSee('<polyline', false)->assertDontSee('Money in by type');
        $this->get('/pos/phones')->assertOk()->assertSee('target="_blank" rel="noopener"', false);
        $this->get('/pos/phones/list')->assertOk()->assertDontSee('<details >', false);
        $this->post('/pos/accounts/new', ['name' => 'Quay Phones', 'kind' => 'customer'])->assertRedirect('/pos/accounts/new?kind=customer');
        $pay = ['direction' => 'in', 'amount' => '5', 'method' => 'bank', 'paid_on' => now()->toDateString(), 'branch_id' => $this->branch->id];
        $this->post("/pos/accounts/$c->id/money", $pay + ['again' => 1, 'request_key' => (string) Str::uuid()])->assertRedirect('/pos/accounts/pay?way=in');
        $this->post("/pos/accounts/$c->id/money", $pay + ['request_key' => (string) Str::uuid()])->assertRedirect("/pos/accounts/$c->id");
        $this->post('/pos/phones/move', ['imeis' => $this->imei(3), 'to' => 'qc'])->assertSessionHasNoErrors();
        $this->get('/pos/phones/moves')->assertOk()->assertSee('rel="noopener"', false);
        $url = $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $c->ra_customer_id, 'pay' => 'account', 'expect' => $this->price(2), 'lines' => [['s' => $this->imei(2), 'p' => number_format($this->price(2) / 100, 2, '.', '')]]])->assertOk()->json('url');
        $this->assertStringEndsWith('/pos/phones/sale', $url);
        $this->get('/pos/phones/sale')->assertOk()->assertSee('is saved. It is on the Sales list.');
    }

    public function test_other_items_show_their_supplier_and_can_be_picked_by_count(): void
    {
        $this->actingAs($this->owner)->post('/pos/phones/add', ['x' => 1]);
        PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, [], ['new_supplier' => 'Case House', 'reference' => 'C1', 'received_on' => '2026-12-20', 'request_key' => (string) Str::uuid(), 'items' => [['product_id' => 0, 'name' => 'Clear case', 'quantity' => 4, 'each' => 150, 'sale' => 500]]]);
        $this->get('/pos/phones/other-items')->assertOk()->assertSee('Clear case')->assertSee('Case House')->assertSee('£6.00');
        $this->get('/pos/phones/other-items?count=plus')->assertOk()->assertSee('Clear case');
        $this->get('/pos/phones/other-items?count=none')->assertOk()->assertDontSee('Clear case');
        $this->actingAs($this->other)->get('/pos/phones/other-items')->assertOk()->assertDontSee('Clear case');
    }

    public function test_the_two_more_checks_find_what_is_wrong(): void
    {
        $this->stock(1, 2);
        $c = $this->add('Harbour Mobiles');
        $this->post("/pos/accounts/$c->id/money", ['direction' => 'in', 'amount' => '50', 'method' => 'bank', 'paid_on' => now()->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $x = fn () => PhoneChecks::all($this->shop, [(int) $this->branch->id]);
        $this->assertCount(8, $x());
        $this->assertSame([[], []], [$x()['twice']['rows'], $x()['paid']['rows']]);
        DB::table('ra_account_money')->update(['left_pence' => 100]);
        $this->assertCount(1, $x()['paid']['rows']);
        $this->get('/pos/phones/checks')->assertOk()->assertSee('Account payments that don');
    }

    public function test_user_activity_is_by_person_and_only_this_shop(): void
    {
        $this->stock(1, 1);
        $this->actingAs($this->other)->post('/pos/phones/names', ['of' => 'make', 'name' => 'Nokia']);
        $this->actingAs($this->owner)->get('/pos/phones/user-activity')->assertOk()->assertSee('Person one')->assertSee('Stock in')->assertDontSee('Person two');
    }

    public function test_everything_still_works_before_the_update_has_run(): void
    {
        $this->stock(1, 2);
        (require database_path('migrations/2026_12_31_160000_add_own_names_and_levels_for_phone_traders.php'))->down();
        $this->assertFalse(Schema::hasTable('ra_phone_names'));
        $this->actingAs($this->owner);
        foreach (['', '/dashboard', '/move', '/moves', '/names', '/prices', '/list', '/add', '/trade-in', '/checks', '/settings', '/returns/new/supplier'] as $u) $this->get('/pos/phones'.$u)->assertOk();
        $this->get('/pos/phones/levels')->assertNotFound();
        $this->post('/pos/phones/move', ['imeis' => $this->imei(1), 'to' => 'held'])->assertSessionHasNoErrors();
        $this->stock(5, 1);
        (require database_path('migrations/2026_12_31_160000_add_own_names_and_levels_for_phone_traders.php'))->up();
        $this->get('/pos/phones/levels')->assertOk()->assertSee('iPhone 13');
    }
}
