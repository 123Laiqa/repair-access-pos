<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneMenu, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The phone trader menu, the one kind of list, the dashboard, prices by kind, names, and one payment page. Made-up people and numbers. */
class RaPhoneLayoutTest extends TestCase
{
    use RefreshDatabase;

    private User $owner; private User $manager; private User $other; private RaBranch $branch; private int $shop;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        [$this->owner, $this->branch] = $this->shop('one');
        [$this->other] = $this->shop('two');
        $this->shop = (int) $this->owner->ra_shop_id;
        $this->manager = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $this->manager->id, 'created_at' => now(), 'updated_at' => now()]);
        config(['ra_phone_trade.shops' => (string) $this->shop, 'ra_financial.actions_enabled' => true]);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "layout-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "layout-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(int $from, int $n, string $model = 'iPhone 13', string $sale = '150'): object
    {
        return PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'Apple', 'model' => $model, 'capacity' => '128', 'grade' => 'A', 'colour' => $i % 2 ? 'Blue' : 'Black', 'imei' => $this->imei($i), 'purchase' => '100', 'sale' => $sale], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => 'D1', 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    private function add(string $name, string $kind = 'customer'): object
    {
        $this->actingAs($this->owner)->post('/pos/accounts/new', ['name' => $name, 'kind' => $kind])->assertSessionHasNoErrors();
        return Accounts::find($this->shop, (int) DB::table('ra_trade_accounts')->max('id'));
    }

    private function sell(array $imeis, ?int $customer, array $d): int
    {
        $url = $this->actingAs($this->owner)->postJson('/pos/phones/sale', $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $customer, 'lines' => array_map(fn ($n) => ['s' => $this->imei($n), 'p' => '150'], $imeis), 'expect' => 15000 * count($imeis)])->assertOk()->json('url');
        return (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH));
    }

    private function agree(object $a): int
    {
        $x = Accounts::find($this->shop, (int) $a->id); $l = Accounts::lines($this->shop, $x); $b = Accounts::balance($this->shop, $x);
        $this->assertSame($b, $l ? end($l)[7] : 0, 'the statement ends on the balance');
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)), 'the trial balance balances');
        return $b;
    }

    public function test_the_menu_shows_for_this_shop_marks_the_page_and_can_be_changed_back(): void
    {
        $home = $this->actingAs($this->owner)->get('/pos/phones?place=qc')->assertOk()->assertSee('pt-menu', false)->assertSee('Quick links')->assertSee('All other pages')->assertSee('Trade one');
        $this->assertSame(1, preg_match_all('/class="nav-link active"[^>]*>In QC</', $home->getContent()));
        // Every link in the menu opens. The till count page's own routes are only made when that switch is on from the start.
        config(['ra_financial.actions_enabled' => false]);
        $this->be($this->owner);
        $n = 0; $bad = [];
        foreach (PhoneMenu::groups($this->owner) as $g) foreach ($g['items'] as $i) if (isset($i['url'])) { if (!in_array($this->get($i['url'])->getStatusCode(), [200, 302], true)) $bad[] = $i['url'].' '.$this->get($i['url'])->getStatusCode(); $n++; }
        $this->assertSame([], $bad);
        foreach (PhoneMenu::QUICK as [$w, $route, $params]) $this->get(route($route, $params))->assertOk();
        $this->assertGreaterThan(50, $n);
        // Managers don't get the owner's pages, or ones the owner took away.
        $words = fn ($u) => collect(PhoneMenu::groups($u))->pluck('items')->flatten(1)->pluck('words')->filter()->all();
        $this->assertContains('Journal', $words($this->owner)); $this->assertNotContains('Journal', $words($this->manager)); $this->assertContains('Phone prices', $words($this->manager));
        PhoneRules::save($this->shop, (int) $this->owner->id, [], [$this->manager->id => ['prices', 'accounts']]);
        $this->assertNotContains('Phone prices', $words($this->manager));
        $this->actingAs($this->manager)->get('/pos/phones/prices')->assertForbidden();
        $this->get('/pos/accounts/pay')->assertForbidden();
        $this->get('/pos/phones/dashboard')->assertOk();
        PhoneRules::save($this->shop, (int) $this->owner->id, ['menu' => 'usual'] + PhoneRules::DEFAULTS, []);
        $this->actingAs($this->owner)->get('/pos/phones')->assertOk()->assertDontSee('pt-quick', false);
        // Another shop has neither the menu nor the pages.
        $this->assertFalse(PhoneMenu::on($this->other));
        foreach (['dashboard', 'prices', 'names'] as $u) $this->actingAs($this->other)->get("/pos/phones/$u")->assertNotFound();
        $this->get('/pos/accounts/pay')->assertNotFound();
    }

    public function test_lists_search_at_the_foot_page_total_and_export_what_is_shown(): void
    {
        $this->stock(1, 3); $this->stock(4, 2, 'iPhone 14');
        $this->actingAs($this->owner)->get('/pos/phones/deliveries')->assertOk()->assertSeeInOrder(['Export', 'Print', 'Reset', 'Reload', 'North Supply', 'Showing 1 to 2 of 2', 'Previous', 'Next'])->assertSee('Open again for late phones')->assertSee('£500.00');
        $this->get('/pos/phones/deliveries?f[cost]=300')->assertSee('Showing 1 to 1 of 1')->assertSee('£300.00');
        $this->get('/pos/phones/deliveries?f[supplier]=nobody')->assertSee('Nothing matches.');
        $this->get('/pos/phones/deliveries?state=finished')->assertSee('Everything has arrived.');
        $this->get('/pos/phones/deliveries?rows=7')->assertSessionHasErrors('rows');
        $csv = $this->get('/pos/phones/deliveries?f[cost]=300&format=csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Supplier', $csv); $this->assertSame(2, substr_count(trim($csv), "\n") + 1);
        $this->post('/pos/phones/costs', ['imeis' => $this->imei(1), 'cost' => '12.50', 'what' => 'Screen'])->assertSessionHasNoErrors();
        $this->get('/pos/phones/costs?list=1')->assertOk()->assertSee('Screen')->assertSee('£12.50')->assertSee('Take this cost off')->assertDontSee('Add to one phone or many');
        $this->post('/pos/phones/move', ['imeis' => $this->imei(2), 'to' => 'qc'])->assertSessionHasNoErrors();
        $this->get('/pos/phones/moves?f[to]=x&to=qc')->assertOk()->assertSee($this->imei(2));
        $this->get('/pos/phones?place=qc')->assertSee($this->imei(2))->assertDontSee($this->imei(3));
        foreach (['/pos/phones/returns', '/pos/phones/returns?kind=supplier', '/pos/accounts', '/pos/accounts?show=owe_us', '/pos/accounts/sent', '/pos/accounts/sales'] as $u) { $this->get($u)->assertOk()->assertSee('Reload'); $this->get($u.(str_contains($u, '?') ? '&' : '?').'format=xlsx')->assertOk(); }
    }

    public function test_the_dashboard_adds_up_and_leaves_other_shops_out(): void
    {
        $this->stock(1, 4);
        $c = $this->add('Corner Phones');
        $this->sell([1, 2], (int) $c->ra_customer_id, ['pay' => 'account']);
        $this->sell([3], null, ['pay' => 'cash']);
        DB::table('ra_sales')->insert(['ra_shop_id' => $this->other->ra_shop_id, 'ra_branch_id' => DB::table('ra_branches')->where('ra_shop_id', $this->other->ra_shop_id)->value('id'), 'user_id' => $this->other->id, 'subtotal_pence' => 99900, 'vat_pence' => 0, 'total_pence' => 99900, 'paid_pence' => 99900, 'payment_method' => 'cash', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/phones/dashboard')->assertOk()->assertSee('£450.00 from 2 sales')->assertDontSee('£999.00')->assertSeeInOrder(['Sales', 'Top selling', 'iPhone 13', 'Repairs today', 'Booked in', 'Handed over', 'Phones by place', 'Unprocessed', 'QC', 'Stock']);
        $this->get('/pos/phones/dashboard?from=2026-01-01&to=2026-12-31')->assertOk()->assertSee('Jan 2026')->assertSee('each month', false);
        $this->get('/pos/phones/dashboard?from=2020-01-01&to=2026-12-31')->assertSessionHasErrors('from');
    }

    public function test_one_price_goes_on_every_phone_of_a_kind(): void
    {
        $this->stock(1, 3); $this->stock(4, 1, 'iPhone 14', '300');
        $page = $this->actingAs($this->owner)->get('/pos/phones/prices')->assertOk()->assertSee('iPhone 14')->getContent();
        preg_match('/data-key="([a-f0-9]{20})" data-n="3"/', $page, $k);
        $this->postJson('/pos/phones/prices', ['key' => $k[1], 'price' => '165.50', 'count' => 2])->assertStatus(422);
        $this->postJson('/pos/phones/prices', ['key' => $k[1], 'price' => 'lots', 'count' => 3])->assertStatus(422);
        $this->postJson('/pos/phones/prices', ['key' => $k[1], 'price' => '165.50', 'count' => 3])->assertOk()->assertJson(['price' => '165.50', 'message' => '£165.50 on 3 phones.']);
        $this->assertSame([16550, 16550, 16550, 30000], DB::table('ra_unit_details')->where('ra_shop_id', $this->shop)->orderBy('ra_serial_unit_id')->pluck('sale_pence')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'phones.price_set')->count());
        $this->postJson('/pos/phones/prices', ['key' => str_repeat('a', 20), 'price' => '1', 'count' => 1])->assertStatus(422);
        foreach (['make' => 'Apple', 'model' => 'iPhone 14', 'grade' => 'A'] as $of => $w) $this->get("/pos/phones/names?of=$of")->assertOk()->assertSee($w)->assertSee('Active');
    }

    public function test_money_goes_in_and_out_from_one_page_and_a_sale_can_land_in_a_named_bank(): void
    {
        $this->stock(1, 4);
        $c = $this->add('Corner Phones'); $b = $this->add('Business bank', 'bank'); $b2 = $this->add('Savings', 'bank');
        $this->get('/pos/accounts/pay?way=in&account='.$c->id)->assertOk()->assertSee('Receive a payment')->assertSee('Corner Phones')->assertSee('Business bank');
        $this->get('/pos/accounts/pay?way=out')->assertOk()->assertSee('Make a payment');
        $this->get('/pos/accounts/pay?way=journal')->assertOk()->assertSee('Goes down');
        $this->actingAs($this->manager)->get('/pos/accounts/pay?way=journal')->assertForbidden();
        // Paid by bank straight into the chosen account.
        $one = $this->sell([1], (int) $c->ra_customer_id, ['pay' => 'bank', 'bank_account_id' => $b->id]);
        $this->assertSame([15000, 0], [$this->agree($b), $this->agree($c)]);
        $this->assertSame([(int) $b->id, 15000], array_map('intval', array_values((array) DB::table('ra_sale_extras')->where('ra_sale_id', $one)->first(['bank_account_id', 'bank_pence']))));
        // Part cash, part bank: only the bank part goes there.
        $this->sell([2], (int) $c->ra_customer_id, ['pay' => 'split', 'cash' => '50', 'bank' => '60', 'bank_account_id' => $b->id]);
        $this->assertSame([21000, 4000], [$this->agree($b), $this->agree($c)]);
        // Someone else's account, or one that isn't a bank, is refused before anything is saved.
        $was = DB::table('ra_sales')->count();
        $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => null, 'lines' => [['s' => $this->imei(3), 'p' => '150']], 'pay' => 'bank', 'expect' => 15000, 'bank_account_id' => $c->id])->assertStatus(422);
        $this->assertSame($was, DB::table('ra_sales')->count());
        // Cash never names a bank.
        $cash = $this->sell([3], null, ['pay' => 'cash', 'bank_account_id' => $b->id]);
        $this->assertNull(DB::table('ra_sale_extras')->where('ra_sale_id', $cash)->value('bank_account_id'));
        $this->post("/pos/accounts/$b->id/merge", ['into' => $b2->id, 'sure' => 1])->assertSessionHasNoErrors();
        $this->assertSame(21000, $this->agree($b2));
    }

    public function test_the_sale_page_keeps_the_agreed_places_and_a_new_account_comes_straight_back(): void
    {
        $this->actingAs($this->owner)->get('/pos/phones/sale')->assertOk()->assertSeeInOrder(['Date of sale', 'Customer', 'Draft sales', 'New account', 'Note on the receipt', 'Sale type', 'Items', 'Add a product', 'Paste many IMEIs', 'Scan an IMEI', 'Search', 'Grand total', 'Every item'], false);
        $j = $this->postJson('/pos/accounts/new', ['name' => 'Dale Mobiles', 'kind' => 'customer', 'phone' => '07700 900111'])->assertOk()->json();
        $this->assertSame(['Dale Mobiles', '07700 900111'], [$j['name'], $j['phone']]);
        $this->assertSame('Dale Mobiles', DB::table('ra_customers')->where('ra_shop_id', $this->shop)->where('id', $j['customer'])->value('name'));
        $this->stock(1, 2);
        $s = $this->sell([1, 2], $j['customer'], ['pay' => 'account']);
        $this->get('/pos/phones/returns/new/customer?sale='.$s)->assertOk()->assertSee($this->imei(1))->assertSee($this->imei(2));
        $this->get('/pos/accounts/sales')->assertOk()->assertSee('Print receipt')->assertSee('Email the PDF')->assertSee('Take it back')->assertSee('Send on WhatsApp');
    }
}
