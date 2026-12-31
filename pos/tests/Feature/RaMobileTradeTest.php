<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneStock, TradeApp};
use App\Services\RaMobileStaff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail, Route};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The phone trader's view in the staff app: the web pages' own rules and saving code, asked for by the phone. */
class RaMobileTradeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private RaBranch $branch; private RaBranch $away;
    private const API = '/api/v1/staff/trade/';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests(); Mail::fake();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other, $this->away] = $this->shop('two');
        config(['ra_phone_trade.shops' => $this->owner->ra_shop_id.','.$this->other->ra_shop_id, 'ra_mobile_staff.enabled' => true, 'ra_mobile_staff.full_app' => true, 'ra_mobile_staff.app_pages_shops' => 'all',
            'ra_mobile_staff.trade_shops' => (string) $this->owner->ra_shop_id, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "App Shop $n", 'slug' => "app-$n", 'contact_email' => "$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "app-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function phone(User $u): self
    {
        $token = 'ramob_'.Str::random(48);
        DB::table('ra_mobile_sessions')->insert(['ra_shop_id' => $u->ra_shop_id, 'user_id' => $u->id, 'token_hash' => hash('sha256', $token), 'credential_stamp' => RaMobileStaff::stamp($u->fresh()), 'device_name' => 'Test phone', 'platform' => 'android', 'expires_at' => now()->addDay(), 'last_used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function look(string $job, ?User $u = null) { return $this->phone($u ?? $this->owner)->getJson(self::API.$job); }
    private function send(string $job, array $d, ?User $u = null) { return $this->phone($u ?? $this->owner)->postJson(self::API.$job, $d); }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
        $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(int ...$n): object
    {
        $rows = array_map(fn ($i) => ['imei' => $this->imei($i), 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128GB', 'grade' => 'A', 'colour' => 'Black', 'purchase' => '200', 'sale' => '250', 'tax' => 'standard'], $n);
        return PhoneStock::save((int) $this->owner->ra_shop_id, (int) $this->branch->id, (int) $this->owner->id, $rows, ['new_supplier' => 'Test Supplier', 'received_on' => '2026-12-20', 'request_key' => (string) Str::uuid()]);
    }

    private function customer(string $n = 'Buyer'): int
    {
        return DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->owner->ra_shop_id, 'name' => $n, 'phone' => '07000000001', 'address' => '2 Test Road', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sell(array $imeis, int $expect, array $d = [])
    {
        return $this->send('sale-save', $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'card', 'sale_type' => 'Wholesale', 'lines' => array_map(fn ($i) => ['s' => $this->imei($i), 'i' => null, 'q' => 1, 'p' => '250.00', 't' => null], $imeis), 'expect' => $expect]);
    }

    public function test_it_is_off_by_default_and_other_shops_and_people_keep_their_own_view(): void
    {
        $this->assertSame('0', (require config_path('ra_mobile_staff.php'))['trade_shops']);
        $this->phone($this->owner)->getJson('/api/v1/staff/setup')->assertOk()->assertJsonPath('trade.may.accounts', true)->assertJsonPath('desk', null);
        $this->look('home')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        // The other shop has the same phone pages on the web, but not this view in the app.
        $this->phone($this->other)->getJson('/api/v1/staff/setup')->assertOk()->assertJsonPath('trade', null);
        $this->look('home', $this->other)->assertNotFound();
        foreach (['cashier', 'technician'] as $role) {
            $p = $this->person($role, $role, (int) $this->owner->ra_shop_id);
            $this->phone($p)->getJson('/api/v1/staff/setup')->assertOk()->assertJsonPath('trade', null);
            $this->look('home', $p)->assertNotFound();
        }
        // The test shop also has the practice dashboard: the view still shows. A shop's own real dashboard always comes first.
        $id = (int) $this->owner->ra_shop_id;
        config(['ra_spt.sample_shop_ids' => [$id], 'ra_spt.base_url' => 'https://desk.example.test/api', 'ra_spt.token' => 'synthetic', 'ra_spt.enabled' => true, 'ra_mobile_staff.full_app_practice_only' => false]);
        $this->phone($this->owner)->getJson('/api/v1/staff/setup')->assertOk()->assertJsonPath('desk.practice', true)->assertJsonPath('trade.may.accounts', true);
        config(['ra_spt.shop_ids' => [$id], 'ra_spt.sample_shop_ids' => []]);
        $this->phone($this->owner)->getJson('/api/v1/staff/setup')->assertOk()->assertJsonPath('desk.practice', false)->assertJsonPath('trade', null);
        config(['ra_spt.shop_ids' => []]);
        $this->flushHeaders()->getJson(self::API.'home')->assertUnauthorized();
        foreach (['ra_mobile_staff.trade_shops' => '0', 'ra_phone_trade.shops' => '0', 'ra_mobile_staff.app_pages_shops' => '0', 'ra_mobile_staff.full_app' => false] as $k => $v) {
            $was = config($k); config([$k => $v]);
            $this->look('home')->assertNotFound();
            config([$k => $was]);
        }
        $this->look('settings')->assertNotFound();
        $this->look('sale-save')->assertStatus(405);
        $this->look('delivery')->assertNotFound();
        $this->look('home/3')->assertNotFound();
        foreach (TradeApp::JOBS as $job => [, $route]) $this->assertTrue(Route::has($route), $job);
    }

    public function test_the_menu_is_the_shops_own_fourteen_sections_and_leaves_out_what_the_app_leaves_out(): void
    {
        $menu = $this->phone($this->owner)->getJson('/api/v1/staff/setup')->assertOk()->json('trade.menu');
        $this->assertSame(['home', 'stock', 'costs', 'trade', 'alert', 'accounts', 'places', 'items', 'buying', 'sales', 'repairs', 'moves', 'people', 'more'], array_column($menu, 'key'));
        foreach ($menu as $g) foreach ($g['items'] as $i) if (isset($i['to'])) {
            $this->assertStringStartsWith('/', $i['to']);
            $this->assertStringNotContainsString('eva', strtolower($i['words'].$i['to']));
        }
    }

    public function test_every_screen_opens_with_and_without_records(): void
    {
        $look = ['home', 'stock', 'stock?place=qc', 'tree', 'find', 'rates', 'deliveries?state=open', 'add', 'move', 'return/customer', 'return/supplier', 'sale', 'drafts', 'sales', 'tradein', 'repairs', 'repairs?show=all', 'repair-new', 'handover', 'accounts', 'accounts?show=owe_us', 'pay?way=in', 'day'];
        foreach ($look as $l) $this->look($l)->assertOk();
        $b = $this->stock(1, 2);
        $this->sell([1], 25000, ['customer_id' => $this->customer(), 'pay' => 'account'])->assertOk();
        foreach ($look as $l) $this->look($l)->assertOk();
        $this->look('stock')->assertJsonPath('count', 1)->assertJsonPath('rows.0.name', 'Apple iPhone 13 128GB')->assertJsonPath('rows.0.price', 25000)->assertJsonPath('places.in_stock', 1);
        $this->look('delivery/'.$b->id)->assertOk()->assertJsonCount(2, 'units')->assertJsonPath('batch.unit_count', 2);
        $this->look('find?q='.$this->imei(1))->assertOk()->assertJsonPath('h.u.status', 'sold')->assertJsonPath('h.sales.0.line_pence', 25000);
        $this->look('sales')->assertJsonPath('rows.0.company', 'Buyer')->assertJsonPath('rows.0.due', 25000);
        $a = $this->look('accounts?show=owe_us')->assertJsonPath('owed', 25000)->assertJsonPath('rows.0.name', 'Buyer')->assertJsonPath('rows.0.balance', 25000)->json('rows.0.n');
        $this->look("account/$a")->assertOk()->assertJsonPath('balance', 25000)->assertJsonPath('lines.0.plus', 25000);
        $k = $this->look('stock?by=model&place=in_stock')->assertOk()->assertJsonCount(1, 'kinds')->assertJsonPath('kinds.0.name', 'Apple iPhone 13 128GB')->assertJsonPath('kinds.0.n', 1)->json('kinds.0.key');
        $this->look("stock?by=$k&place=in_stock")->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.serial', $this->imei(2));
        $this->look("stock?by=$k&place=qc")->assertOk()->assertJsonCount(0, 'rows');
        foreach (['add', 'sale', 'tradein', 'repair-new', 'pay?way=in', 'day', 'stock'] as $l) { $at = $this->look($l)->json('branches.0'); $this->assertGreaterThan(0, $at['id'] ?? 0, $l); $this->assertNotEmpty($at['name'], $l); }
        // A download is not a screen, and nothing outside the named parts of a record leaves the server.
        $this->look('stock?format=xlsx')->assertOk()->assertJsonPath('count', 1);
        $this->assertStringNotContainsString('ra_shop_id', $this->look('stock')->getContent().$this->look('accounts')->getContent().$this->look('sales')->getContent().$this->look('sale')->getContent());
    }

    public function test_a_bulk_sale_works_as_on_the_web_and_saves_once(): void
    {
        $this->stock(1, 2, 3);
        $c = $this->customer();
        $f = $this->look('sale')->assertOk()->json();
        $rows = $this->send('sale-find', ['q' => $this->imei(1)."\n".$this->imei(2)."\n".$this->imei(9), 'branch_id' => $this->branch->id])->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('unknown.0', $this->imei(9))->json('rows');
        $this->assertSame(25000, $rows[0]['p']);
        $d = ['token' => $f['token'], 'branch_id' => $f['branch'], 'customer_id' => $c, 'sale_type' => 'Wholesale', 'pay' => 'split', 'cash' => '100', 'card' => '50', 'bank' => '', 'discount' => '10', 'discount_type' => 'percent',
            'lines' => array_map(fn ($r) => ['s' => $r['s'], 'i' => $r['i'], 'q' => 1, 'p' => '240.00', 't' => null], $rows)];
        // The app's total has to be the server's.
        $this->send('sale-save', $d + ['expect' => 48000])->assertStatus(422);
        $this->assertSame(0, DB::table('ra_sales')->count());
        $to = $this->send('sale-save', $d + ['expect' => 43200])->assertOk()->json('to');
        $this->assertMatchesRegularExpression('#^/pos/sales/\d+$#', $to);
        $this->send('sale-save', $d + ['expect' => 43200])->assertOk()->assertJsonPath('to', $to);
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(43200, (int) DB::table('ra_sales')->value('total_pence'));
        $this->look('accounts?show=owe_us')->assertJsonPath('owed', 28200);
        // Sold already: it can't go twice.
        $this->sell([1], 25000)->assertStatus(422);
        $this->send('draft-save', ['branch_id' => $this->branch->id, 'customer_id' => $c, 'lines' => [['s' => $this->imei(3), 'i' => null, 'q' => 1, 'p' => '245.00']]])->assertOk()->assertJsonStructure(['id']);
        $id = $this->look('drafts')->assertOk()->assertJsonPath('rows.0.customer', 'Buyer')->json('rows.0.id');
        $this->look("sale?draft=$id")->assertOk()->assertJsonPath('draft', $id)->assertJsonPath('pre.lines.0.p', 24500);
        $this->send('sale-add', ['key' => (string) Str::uuid(), 'imei' => $this->imei(8), 'make' => 'Apple', 'model' => 'iPhone 12', 'branch_id' => $this->branch->id])->assertOk()->assertJsonPath('serial', $this->imei(8));
        $w = $this->send('whatsapp/'.basename($to), ['phone' => '07700900121', 'request_key' => (string) Str::uuid()])->assertOk();
        $this->assertStringStartsWith('https://wa.me/447700900121', $w->json('open'));
        $this->assertNull($w->json('to'));
        // The invoice by email, once for one tap, and never for another shop's sale.
        config(['mail.default' => 'array']); \Illuminate\Support\Facades\Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        $mail = ['to' => 'buyer@example.test', 'words' => 'Here is your invoice.', 'files' => 'both', 'request_key' => (string) Str::uuid()];
        foreach ([1, 2] as $_) $this->send('email/'.basename($to), $mail)->assertOk()->assertJsonPath('message', 'Invoice emailed to buyer@example.test.');
        $sent = \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages(); $this->assertCount(1, $sent);
        $this->assertCount(2, $sent[0]->getOriginalMessage()->getAttachments());
        $this->send('email/'.basename($to), ['to' => 'nobody'] + $mail)->assertStatus(422); $this->send('email/'.basename($to), $mail, $this->other)->assertNotFound();
    }

    public function test_returns_come_back_once_and_name_what_cannot(): void
    {
        $this->stock(1, 2);
        $c = $this->customer(); $x = $this->customer('Somebody else');
        $this->sell([1], 25000, ['customer_id' => $c])->assertOk();
        $d = ['imeis' => $this->imei(1).' '.$this->imei(2), 'place' => 'qc', 'money' => 'card', 'category' => 'faulty', 'reason' => 'Battery fault'];
        $this->send('return-check/customer', $d)->assertOk()->assertJsonCount(1, 'check.rows')->assertJsonPath('check.bad.0.0', $this->imei(2))->assertJsonPath('check.pence', 25000);
        $this->send('return-check/customer', ['customer' => "Somebody else #$x"] + $d)->assertOk()->assertJsonCount(0, 'check.rows');
        // The reason is optional, as on the web page.
        $this->send('return-check/customer', ['reason' => ''] + $d)->assertOk()->assertJsonCount(1, 'check.rows');
        $key = (string) Str::uuid();
        foreach ([1, 2] as $n) $this->send('return-save/customer', ['imeis' => $this->imei(1), 'request_key' => $key, 'expect' => 25000] + $d)->assertOk()->assertJsonPath('message', '1 phone returned.');
        $this->assertSame(1, DB::table('ra_phone_returns')->count());
        $this->assertSame('qc', DB::table('ra_serial_units')->where('serial', $this->imei(1))->value('status'));
        $s = DB::table('ra_po_suppliers')->where('ra_shop_id', $this->owner->ra_shop_id)->value('id');
        $this->send('return-check/supplier', ['supplier_id' => $s, 'imeis' => $this->imei(2), 'returned_on' => now('Europe/London')->format('Y-m-d')])->assertOk()->assertJsonPath('check.pence', 20000);
        $this->send('return-save/nobody', $d)->assertNotFound();
    }

    public function test_stock_goes_in_moves_and_finishes(): void
    {
        $today = now('Europe/London')->format('Y-m-d');
        $d = ['branch_id' => $this->branch->id, 'new_supplier' => 'Lantern', 'received_on' => $today, 'expected' => 3, 'place' => 'unprocessed'];
        $check = $this->send('add-check', $d + ['how' => 'type', 'imeis' => $this->imei(1)."\n".$this->imei(2)."\n123", 'same' => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128GB', 'grade' => 'A', 'purchase' => '200', 'sale' => '250']])->assertOk()
            ->assertJsonPath('check.ready', 2)->assertJsonPath('check.problems', 1)->json();
        $to = $this->send('add-save', $d + ['key' => $check['key'], 'leave_out' => 1])->assertOk()->json('to');
        $this->assertMatchesRegularExpression('#^/pos/phones/deliveries/\d+$#', $to);
        $this->send('add-save', $d + ['key' => $check['key'], 'leave_out' => 1])->assertOk()->assertJsonPath('to', $to);
        $this->assertSame(2, DB::table('ra_serial_units')->count());
        $id = basename($to);
        $this->send('move-save', ['imeis' => $this->imei(1), 'to' => 'in_stock', 'grade' => 'B', 'cost' => '15', 'what' => 'Battery', 'result' => 'Passed'])->assertOk()->assertJsonPath('message', '1 phone moved to Stock.');
        $h = $this->look('find?q='.$this->imei(1))->assertOk()->assertJsonPath('h.u.grade', 'B')->assertJsonPath('h.u.extra', 1500)->json('h');
        $this->send('edit/'.$h['u']['id'], ['what' => 'sale', 'value' => '260'])->assertOk()->assertJsonPath('sale', '260.00');
        $this->send('delivery-state/'.$id, ['finished' => 1])->assertOk()->assertJsonPath('message', 'Delivery finished.');
        $this->look('deliveries?state=finished')->assertJsonPath('rows.0.entered', 2)->assertJsonPath('rows.0.n', (int) $id);
        // A finished delivery takes no more phones, and the web page's words come back.
        $this->look('add?delivery='.$id)->assertStatus(422)->assertJsonPath('message', 'This delivery is finished. Open it again first.');
        $this->send('add-save', $d + ['key' => (string) Str::uuid()])->assertStatus(422);
        $key = collect($this->look('rates')->assertOk()->json('rows'))->firstWhere('grade', 'B')['key'];
        $this->send('rate-save', ['key' => $key, 'price' => '270', 'count' => 1])->assertOk()->assertJsonPath('price', '270.00');
    }

    public function test_a_trade_in_pays_the_seller_once(): void
    {
        $d = ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer' => 'Dan Fields', 'rows' => [['imei' => $this->imei(1), 'type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 12', 'purchase' => '95', 'sale' => '149', 'place' => 'qc']], 'then' => 'pay', 'method' => 'cash'];
        $this->send('tradein-save', $d)->assertStatus(422)->assertJsonPath('message', 'Tick that you checked the seller\'s ID.');
        $this->assertSame(0, DB::table('ra_serial_units')->count());
        foreach ([1, 2] as $n) $this->send('tradein-save', $d + ['declared' => 1])->assertOk()->assertJsonPath('message', '1 device is in stock. £95.00 written down as paid to them.');
        $this->assertSame(1, DB::table('ra_serial_units')->where('status', 'qc')->count());
        $this->assertSame(9500, (int) DB::table('ra_account_money')->where('direction', 'out')->sum('pence'));
    }

    public function test_repairs_are_booked_and_handed_over_with_one_payment(): void
    {
        $f = $this->look('repair-new')->assertOk()->json();
        $to = $this->send('repair-save', ['branch_id' => $this->branch->id, 'name' => 'Kofi', 'phone' => '07700900188', 'request_key' => $f['key'], 'items' => [['make' => 'Apple', 'model' => 'iPhone 11', 'fault' => 'Screen', 'cost' => '65']]])->assertOk()->json('to');
        $row = $this->look('booking/'.basename($to))->assertOk()->assertJsonPath('who.name', 'Kofi')->assertJsonPath('rows.0.cost', 6500)->json('rows.0');
        $this->look('repairs')->assertJsonPath('rows.0.id', $row['code'])->assertJsonPath('rows.0.n', $row['id']);
        DB::table('ra_repairs')->where('id', $row['id'])->update(['status' => 'ready']);
        $h = $this->look('handover')->assertOk()->json();
        $this->send('handover-find', ['q' => $row['code']])->assertOk()->assertJsonPath('rows.0.charge', 6500)->assertJsonPath('why', null);
        $this->send('handover-find', ['q' => 'RA-R999'])->assertOk()->assertJsonPath('why', 'No repair has this number or IMEI.');
        $d = ['items' => [['id' => $row['id'], 'charge' => '65.00', 'outcome' => 'repaired']], 'receiver' => 'Kofi', 'method' => 'customer_collection', 'checked' => true, 'pay' => 'card', 'expect' => 6500, 'expect_back' => 0, 'request_key' => $h['key']];
        $sale = $this->send('handover-save', $d)->assertOk()->json('to');
        $this->send('handover-save', $d)->assertOk()->assertJsonPath('to', $sale);
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame('collected', DB::table('ra_repairs')->value('status'));
    }

    public function test_a_payment_lands_on_the_account_once_and_the_day_adds_up(): void
    {
        $this->stock(1);
        $c = $this->customer();
        $this->sell([1], 25000, ['customer_id' => $c, 'pay' => 'account'])->assertOk();
        $a = collect($this->look('pay?way=in')->assertOk()->json('accounts'))->firstWhere('customer', $c);
        $this->assertSame(25000, $a['balance']);
        $d = ['direction' => 'in', 'amount' => '100', 'method' => 'cash', 'paid_on' => now('Europe/London')->format('Y-m-d'), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id];
        foreach ([1, 2] as $n) $this->send('pay-save/'.$a['id'], $d)->assertOk()->assertJsonPath('message', '£100.00 received.');
        $this->look('account/'.$a['id'])->assertJsonPath('balance', 15000);
        $this->look('day')->assertOk()->assertJsonPath('rows.Cash.1', 10000)->assertJsonPath('sold.n', 1)->assertJsonPath('open', null);
        $till = DB::table('ra_cash_sessions')->insertGetId(['ra_shop_id' => $this->owner->ra_shop_id, 'ra_branch_id' => $this->branch->id, 'opened_by' => $this->owner->id, 'status' => 'open', 'opening_pence' => 5000, 'ledger_version' => 2, 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->look('day')->assertJsonPath('open', $till);
        $this->send('day-close', ['till' => $till, 'counted' => '50', 'envelope' => '60'])->assertStatus(422);
        $this->send('day-close', ['till' => $till, 'counted' => '50', 'envelope' => '0', 'counts' => ['5000' => 1]])->assertOk()->assertJsonPath('message', 'Till closed.');
        $this->assertSame('closed', DB::table('ra_cash_sessions')->where('id', $till)->value('status'));
        $this->send('account-save', ['name' => 'New Trader', 'kind' => 'customer'])->assertOk()->assertJsonPath('name', 'New Trader')->assertJsonPath('id', (int) DB::table('ra_trade_accounts')->where('ra_shop_id', $this->owner->ra_shop_id)->max('id'));
    }

    public function test_another_shops_records_never_open(): void
    {
        $b = $this->stock(1);
        $this->sell([1], 25000, ['customer_id' => $c = $this->customer(), 'pay' => 'account'])->assertOk();
        $a = Accounts::forCustomer((int) $this->owner->ra_shop_id, $c)->id;
        config(['ra_mobile_staff.trade_shops' => 'all']);
        $unit = DB::table('ra_serial_units')->value('id');
        $this->look("delivery/$b->id", $this->other)->assertNotFound();
        $this->look("account/$a", $this->other)->assertNotFound();
        $this->look('find?q='.$this->imei(1), $this->other)->assertOk()->assertJsonPath('h', null);
        $this->look('stock?branch='.$this->branch->id, $this->other)->assertForbidden();
        $this->look('stock?by=model', $this->other)->assertOk()->assertJsonCount(0, 'kinds');
        $this->look('stock?by=model&branch='.$this->branch->id, $this->other)->assertForbidden();
        $this->look('sale?branch='.$this->branch->id, $this->other)->assertForbidden();
        $this->send("edit/$unit", ['what' => 'sale', 'value' => '1'], $this->other)->assertNotFound();
        $this->send("pay-save/$a", ['direction' => 'in', 'amount' => '1', 'method' => 'cash', 'paid_on' => now('Europe/London')->format('Y-m-d'), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->away->id], $this->other)->assertNotFound();
        $this->send('sale-save', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'card', 'lines' => [['s' => $this->imei(1), 'p' => '1']], 'expect' => 100], $this->other)->assertForbidden();
        $this->send('whatsapp/'.DB::table('ra_sales')->value('id'), ['phone' => '07700900121', 'request_key' => (string) Str::uuid()], $this->other)->assertNotFound();
        $this->assertSame(1, DB::table('ra_sales')->count());
    }

    public function test_what_the_owner_took_from_a_manager_and_a_look_only_phone_hold_here_too(): void
    {
        $m = $this->person('manager', 'manager', (int) $this->owner->ra_shop_id);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $m->ra_shop_id, 'ra_branch_id' => $this->branch->id, 'user_id' => $m->id] + (\Schema::hasColumn('ra_branch_user', 'created_at') ? ['created_at' => now(), 'updated_at' => now()] : []));
        $this->look('accounts', $m)->assertOk();
        DB::table('ra_phone_people')->insert(['ra_shop_id' => $m->ra_shop_id, 'user_id' => $m->id, 'updated_by' => $this->owner->id, 'off' => json_encode(['accounts', 'prices', 'returns']), 'created_at' => now(), 'updated_at' => now()]);
        $this->phone($m)->getJson('/api/v1/staff/setup')->assertOk()->assertJsonPath('trade.may.accounts', false)->assertJsonPath('trade.may.delete', true);
        foreach (['accounts', 'pay?way=in', 'rates', 'return/customer'] as $l) $this->look($l, $m)->assertForbidden();
        $this->look('stock', $m)->assertOk();
        $this->send('cost-save', ['imeis' => $this->imei(1), 'cost' => '5'], $m)->assertForbidden();
        $this->stock(1);
        config(['ra_mobile_staff.read_only_shops' => (string) $this->owner->ra_shop_id]);
        $this->look('stock')->assertOk();
        $this->sell([1], 25000)->assertForbidden()->assertJsonPath('error', 'look_only');
        $this->assertSame(0, DB::table('ra_sales')->count());
    }

    /** The app borrows the web page's request for a moment: nothing of it may stay behind. */
    public function test_the_phones_own_request_is_put_back(): void
    {
        $this->look('stock')->assertOk();
        $this->assertStringEndsWith('trade/stock', request()->path());
        $this->look('delivery/999')->assertNotFound();
        $this->assertStringEndsWith('trade/delivery/999', request()->path());
    }
}
