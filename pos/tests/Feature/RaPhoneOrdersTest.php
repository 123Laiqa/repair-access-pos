<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, Currency, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Orders from customers and prices in another currency. Made-up people and numbers. */
class RaPhoneOrdersTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "orders-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "orders-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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


    private function product(string $colour = 'Black'): int
    {
        return (int) DB::table('ra_phone_products')->where('ra_shop_id', $this->shop)->where('colour', $colour)->value('ra_product_id');
    }

    private function order(array $lines, int $customer, array $d = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->postJson('/pos/phones/orders/new', $d + ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $customer, 'ordered_on' => now('Europe/London')->toDateString(), 'sale_type' => 'Wholesale', 'lines' => $lines]);
    }

    public function test_an_order_is_taken_picked_in_two_sales_and_finishes_by_itself(): void
    {
        $this->stock(1, 4);
        $c = (int) $this->add('Harbour Mobiles')->ra_customer_id;
        // Any colour: a name without a colour, made on the order page.
        $any = $this->actingAs($this->owner)->postJson('/pos/phones/orders/item', ['make' => 'Apple', 'model' => 'iPhone 13', 'capacity' => '128', 'grade' => 'A'])->assertOk()->json('rows.0');
        $this->assertSame(0, (int) DB::table('ra_stocks')->where('ra_product_id', $any['i'])->sum('quantity'));
        $key = (string) Str::uuid();
        $lines = [['i' => $any['i'], 'q' => 2, 'p' => '150'], ['i' => $this->product('Blue'), 'q' => 1, 'p' => '150']];
        $url = $this->order($lines, $c, ['request_key' => $key, 'discount' => '10', 'discount_type' => 'percent'])->assertOk()->json('url');
        $this->order($lines, $c, ['request_key' => $key])->assertOk()->assertJson(['url' => $url]);
        $this->assertSame(1, DB::table('ra_phone_orders')->count());
        $o = DB::table('ra_phone_orders')->first();
        $this->assertSame([45000, 4500, 3, 'open'], [(int) $o->goods_pence, (int) $o->off_pence, (int) $o->quantity, $o->status]);
        $this->assertSame(4, DB::table('ra_serial_units')->where('status', 'in_stock')->count());
        $this->get('/pos/phones/orders')->assertOk()->assertSee('Harbour Mobiles')->assertSee('£405.00');
        $this->get("/pos/phones/orders/$o->id")->assertOk()->assertSee('Pick the phones');
        $this->get("/pos/phones/orders/$o->id/print")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/pos/phones/sale?order=$o->id")->assertOk()->assertSee('Order '.$o->id)->assertSee('Harbour Mobiles');
        // The blue one goes to the exact line first, so the "any colour" line still has two to go.
        $first = $this->sell([1], $c, ['pay' => 'bank', 'order_id' => $o->id]);
        $this->assertSame([0, 1], DB::table('ra_phone_order_lines')->orderBy('id')->pluck('picked')->map(fn ($n) => (int) $n)->all());
        $this->assertSame('open', DB::table('ra_phone_orders')->value('status'));
        $this->actingAs($this->owner)->postJson("/pos/phones/orders/$o->id", ['request_key' => $key, 'branch_id' => $this->branch->id, 'customer_id' => $c, 'ordered_on' => now()->toDateString(), 'lines' => $lines])->assertStatus(422);
        $this->sell([2, 3], $c, ['pay' => 'bank', 'order_id' => $o->id]);
        $this->assertSame('done', DB::table('ra_phone_orders')->value('status'));
        $this->get('/pos/phones/orders?state=done')->assertOk()->assertSee('Sent');
        $this->get("/pos/phones/orders/$o->id")->assertOk()->assertSee('#'.$first)->assertDontSee('Pick the phones');
        // A finished order can't take another sale, and that sale leaves nothing behind.
        $sales = DB::table('ra_sales')->count();
        $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $c, 'pay' => 'bank', 'lines' => [['s' => $this->imei(4), 'p' => '150']], 'expect' => 15000, 'order_id' => $o->id])->assertStatus(422);
        $this->assertSame($sales, DB::table('ra_sales')->count());
        $this->post("/pos/phones/orders/$o->id/state", ['open' => 1])->assertSessionHasErrors('order');
    }

    public function test_an_order_can_be_changed_taken_off_and_opened_again_and_stays_in_its_shop(): void
    {
        $this->stock(1, 2);
        $c = (int) $this->add('Harbour Mobiles')->ra_customer_id;
        $this->order([['i' => $this->product(), 'q' => 1, 'p' => '']], $c)->assertStatus(422);
        $this->order([['i' => $this->product(), 'q' => 0, 'p' => '5']], $c)->assertStatus(422);
        $this->order([['i' => 999999, 'q' => 1, 'p' => '5']], $c)->assertStatus(422);
        $this->order([['i' => $this->product(), 'q' => 1, 'p' => '5']], 999999)->assertStatus(422);
        $this->order([['i' => $this->product(), 'q' => 1, 'p' => '100']], $c)->assertOk();
        $id = (int) DB::table('ra_phone_orders')->value('id');
        $this->postJson("/pos/phones/orders/$id", ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer_id' => $c, 'ordered_on' => now()->toDateString(), 'lines' => [['i' => $this->product(), 'q' => 3, 'p' => '110']]])->assertOk();
        $this->assertSame([3, 11000], [(int) DB::table('ra_phone_order_lines')->value('quantity'), (int) DB::table('ra_phone_order_lines')->value('price_minor')]);
        $this->post("/pos/phones/orders/$id/state", ['open' => 0])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', DB::table('ra_phone_orders')->value('status'));
        $this->get("/pos/phones/sale?order=$id")->assertStatus(302);
        $this->post("/pos/phones/orders/$id/state", ['open' => 1])->assertSessionHasNoErrors();
        $this->assertSame('open', DB::table('ra_phone_orders')->value('status'));
        foreach (["/pos/phones/orders/$id", "/pos/phones/orders/$id/print", "/pos/phones/sale?order=$id"] as $u) $this->actingAs($this->other)->get($u)->assertNotFound();
        config(['ra_phone_trade.shops' => 'all']);
        foreach (["/pos/phones/orders/$id", "/pos/phones/orders/$id/print", "/pos/phones/sale?order=$id"] as $u) $this->actingAs($this->other)->get($u)->assertNotFound();
        $this->actingAs($this->person('cat', 'cashier', $this->shop))->get('/pos/phones/orders')->assertForbidden();
    }

    public function test_an_order_comes_from_excel(): void
    {
        $this->actingAs($this->owner)->get('/pos/phones/orders/example')->assertOk();
        $csv = \Illuminate\Http\UploadedFile::fake()->createWithContent('o.csv', "Type,Make,Model,Capacity,Grade,Colour,Quantity,Price\nPhone,Apple,iPhone 15,256GB,A,Blue,5,410.50\nPhone,Samsung,Galaxy S23,128GB,,,2,\n");
        $rows = $this->post('/pos/phones/orders/file', ['file' => $csv], ['Accept' => 'application/json'])->assertOk()->json('rows');
        $this->assertSame([[5, 41050], [2, null]], array_map(fn ($x) => [$x['q'], $x['typed']], $rows));
        $this->assertSame(0, DB::table('ra_phone_orders')->count());
        $bad = \Illuminate\Http\UploadedFile::fake()->createWithContent('o.csv', "Make,Model,Quantity\nApple,iPhone 15,none\n");
        $this->post('/pos/phones/orders/file', ['file' => $bad], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_a_sale_in_dollars_is_saved_in_pounds_and_keeps_what_was_agreed(): void
    {
        $this->assertSame(10000, Currency::pence(12700, ['USD', 1270000]));
        $this->assertSame(1, Currency::pence(1, ['USD', 1270000]));
        $this->assertSame(11811, Currency::pence(15000, ['USD', 1270000]));
        $this->stock(1, 4);
        $a = $this->add('Harbour Mobiles');
        $lines = [['s' => $this->imei(1), 'p' => '150'], ['s' => $this->imei(2), 'p' => '150']];
        $send = ['branch_id' => $this->branch->id, 'customer_id' => (int) $a->ra_customer_id, 'pay' => 'account', 'lines' => $lines, 'currency' => 'USD', 'charge' => '12.70', 'charge_name' => 'Delivery'];
        $this->actingAs($this->owner)->postJson('/pos/phones/sale', $send + ['token' => (string) Str::uuid(), 'expect' => 24622])->assertStatus(422)->assertJsonValidationErrors('rate');
        $this->postJson('/pos/phones/sale', $send + ['token' => (string) Str::uuid(), 'rate' => '1.27', 'expect' => 30000])->assertStatus(422);
        $this->postJson('/pos/phones/sale', $send + ['token' => (string) Str::uuid(), 'rate' => '1.27', 'expect' => 24622])->assertOk();
        $s = DB::table('ra_sales')->first(); $x = DB::table('ra_sale_extras')->first();
        $this->assertSame([24622, 'USD', 1270000, 31270], [(int) $s->total_pence, $x->currency, (int) $x->rate_micro, (int) $x->currency_minor]);
        $this->assertSame(24622, $this->agree($a));
        $this->get('/pos/sales/'.$s->id)->assertOk()->assertSee('US$312.70 at 1.27 to £1');
        $this->get("/pos/accounts/sales/$s->id/pdf")->assertOk();
        // The rate typed last is offered next time, and a payment in dollars is saved in pounds too.
        $this->assertSame(['USD' => '1.27'], Currency::rates($this->shop));
        $this->get('/pos/accounts/pay?way=in')->assertOk()->assertSee('US dollars');
        $this->post("/pos/accounts/$a->id/money", ['direction' => 'in', 'amount' => '127', 'currency' => 'USD', 'rate' => '1.27', 'method' => 'bank', 'paid_on' => now()->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $m = DB::table('ra_account_money')->first();
        $this->assertSame([10000, 'US$127.00 at 1.27 to £1'], [(int) $m->pence, $m->note]);
        $this->assertSame(14622, $this->agree($a));
        // A percentage off works on both.
        $this->postJson('/pos/phones/sale', ['branch_id' => $this->branch->id, 'pay' => 'bank', 'lines' => [['s' => $this->imei(3), 'p' => '100']], 'currency' => 'EUR', 'rate' => '1.25', 'discount' => '10', 'discount_type' => 'percent', 'token' => (string) Str::uuid(), 'expect' => 7200])->assertOk();
        $this->assertSame([9000, 'EUR'], [(int) DB::table('ra_sale_extras')->orderByDesc('ra_sale_id')->value('currency_minor'), DB::table('ra_sale_extras')->orderByDesc('ra_sale_id')->value('currency')]);
    }

    public function test_a_delivery_bought_in_dirhams_costs_pounds(): void
    {
        $send = ['branch_id' => $this->branch->id, 'new_supplier' => 'Gulf Supply', 'received_on' => now('Europe/London')->toDateString(), 'expected' => 5, 'currency' => 'AED', 'rate' => '4.65', 'how' => 'type', 'imeis' => $this->imei(1)."\n".$this->imei(2), 'same' => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 14', 'purchase' => '930', 'sale' => '250']];
        $page = $this->actingAs($this->owner)->post('/pos/phones/add/check', $send)->assertOk()->assertSee('£200.00')->assertSee('AED 930.00');
        preg_match('/name="key" value="([^"]+)"/', $page->getContent(), $k);
        $this->post('/pos/phones/add', array_diff_key($send, ['how' => 1, 'imeis' => 1, 'same' => 1]) + ['key' => $k[1]])->assertSessionHasNoErrors();
        $b = DB::table('ra_phone_batches')->first();
        $this->assertSame([40000, 'AED', 186000], [(int) $b->cost_pence, $b->currency, (int) $b->currency_minor]);
        $this->assertSame([20000, 25000], [(int) DB::table('ra_unit_details')->value('purchase_pence'), (int) DB::table('ra_unit_details')->value('sale_pence')]);
        $this->get("/pos/phones/deliveries/$b->id")->assertOk()->assertSee('AED 1,860.00 at 4.65 to £1');
        $this->get("/pos/phones/add?delivery=$b->id")->assertOk();
    }

    public function test_a_draft_keeps_its_currency_and_order(): void
    {
        $this->stock(1, 2);
        $c = (int) $this->add('Harbour Mobiles')->ra_customer_id;
        $this->order([['i' => $this->product('Blue'), 'q' => 1, 'p' => '190.50']], $c, ['currency' => 'USD', 'rate' => '1.27'])->assertOk();
        $o = DB::table('ra_phone_orders')->first();
        $this->assertSame([15000, 'USD'], [(int) $o->goods_pence, $o->currency]);
        $id = $this->postJson('/pos/phones/draft', ['branch_id' => $this->branch->id, 'customer_id' => $c, 'lines' => [['s' => $this->imei(1), 'p' => '190.50']], 'currency' => 'USD', 'rate' => '1.27', 'order_id' => $o->id])->assertOk()->json('id');
        $this->assertSame(15000, (int) DB::table('ra_phone_drafts')->value('pence'));
        $this->get("/pos/phones/sale?draft=$id")->assertOk()->assertSee('Order '.$o->id)->assertSee('19050');
        $this->get("/pos/phones/drafts/$id/print")->assertOk();
        $this->sell([1], $c, ['pay' => 'bank', 'currency' => 'USD', 'rate' => '1.00', 'order_id' => $o->id, 'draft_id' => $id]);
        $this->assertSame('done', DB::table('ra_phone_orders')->value('status'));
    }
}
