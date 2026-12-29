<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneAsk, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Drafts, trade-ins, corrected and back-dated sales, laptops, orders from a file, monthly costs, questions, checks and who may do what. Made-up people and numbers. */
class RaPhoneExtrasTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "extras-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "extras-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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

    private function sale(array $lines, array $d = []): array
    {
        return $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => null, 'lines' => $lines, 'pay' => 'cash', 'expect' => 15000];
    }

    private function no(string $url): int
    {
        return (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH));
    }

    public function test_a_draft_is_kept_opened_again_printed_and_goes_when_the_sale_is_made(): void
    {
        $this->stock(1, 3);
        $c = $this->add('Corner Phones');
        $line = fn ($n, $p = '140') => ['s' => $this->imei($n), 'i' => null, 'n' => 'Apple iPhone 13', 'q' => 1, 'p' => $p];
        $d = ['branch_id' => $this->branch->id, 'customer_id' => $c->ra_customer_id, 'sale_type' => 'Shop', 'note' => 'Back on Friday', 'lines' => [$line(1), $line(2, '')]];
        $id = $this->postJson('/pos/phones/draft', $d)->assertOk()->json('id');
        $this->assertSame($id, $this->postJson('/pos/phones/draft', ['id' => $id, 'lines' => [$line(1), $line(2), $line(3)]] + $d)->assertOk()->json('id'));
        $this->assertSame(1, DB::table('ra_phone_drafts')->count());
        $this->assertSame(3, DB::table('ra_serial_units')->where('status', 'in_stock')->count(), 'a draft holds nothing back');
        $this->sell(3, 0, ['pay' => 'cash']);
        $page = $this->get("/pos/phones/sale?draft=$id")->assertOk()->assertSee('Back on Friday')->getContent();
        $set = json_decode(preg_match('#id="s-set">(.*?)</script>#s', $page, $m) ? $m[1] : '', true);
        $this->assertCount(2, $set['draft']['lines']);
        $this->assertSame(14000, $set['draft']['lines'][0]['p']);
        $this->assertStringContainsString('already sold', $set['draft']['bad'][0]);
        $this->assertSame((int) $c->ra_customer_id, $set['draft']['customer']);
        $this->get('/pos/phones/drafts')->assertOk()->assertSee('Corner Phones');
        $this->assertStringStartsWith('%PDF', $this->get("/pos/phones/drafts/$id/print")->assertOk()->getContent());
        $this->actingAs($this->other)->get("/pos/phones/sale?draft=$id")->assertNotFound();
        $this->delete("/pos/phones/drafts/$id");
        $this->assertSame(1, DB::table('ra_phone_drafts')->count(), 'another shop can\'t remove it');
        $this->actingAs($this->owner)->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']], ['draft_id' => $id]))->assertOk();
        $this->assertSame(0, DB::table('ra_phone_drafts')->count());
        $this->assertNull($this->postJson('/pos/phones/draft', ['id' => $id] + $d)->assertOk()->json('id'), 'a late save does not bring it back');
    }

    public function test_an_unknown_imei_is_added_from_the_sale_and_a_sale_can_be_dated_earlier(): void
    {
        $this->stock(1, 2);
        $this->actingAs($this->owner);
        $this->assertSame([$this->imei(9)], $this->postJson('/pos/phones/sale/find', ['q' => $this->imei(9).' '.$this->imei(1), 'branch_id' => $this->branch->id])->assertOk()->json('unknown'));
        $new = ['key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'imei' => $this->imei(9), 'make' => 'Apple', 'model' => 'iPhone 12', 'purchase' => '80'];
        $this->assertSame($this->imei(9), $this->postJson('/pos/phones/sale/add-phone', $new)->assertOk()->json('serial'));
        $this->postJson('/pos/phones/sale/add-phone', $new)->assertOk();
        $this->assertSame(2, DB::table('ra_phone_batches')->count());
        $this->postJson('/pos/phones/sale/add-phone', ['key' => (string) Str::uuid()] + $new)->assertUnprocessable();

        $on = now('Europe/London')->subDays(3)->format('Y-m-d');
        $this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']], ['sold_on' => $on]))->assertUnprocessable();
        $this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']], ['sold_on' => now()->addDays(2)->format('Y-m-d'), 'pay' => 'card']))->assertUnprocessable();
        $id = $this->no($this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']], ['sold_on' => $on, 'pay' => 'card']))->assertOk()->json('url'));
        $this->assertStringStartsWith($on, DB::table('ra_sales')->where('id', $id)->value('created_at'));
        $this->assertStringStartsWith($on, (string) DB::table('ra_payments')->where('ra_sale_id', $id)->value('created_at'));
        $this->get('/pos/sales/'.$id)->assertOk()->assertSee($on);
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'phones.sale_dated')->count());
    }

    public function test_correcting_a_sale_takes_the_phones_back_and_opens_them_again(): void
    {
        $this->stock(1, 2);
        $c = $this->add('Corner Phones');
        $sale = $this->no($this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150'], ['s' => $this->imei(2), 'p' => '150']], ['customer_id' => $c->ra_customer_id, 'pay' => 'bank', 'expect' => 30000, 'note' => 'First go']))->assertOk()->json('url'));
        $this->get('/pos/accounts/sales')->assertOk()->assertSee("/pos/phones/correct/$sale", false);
        $this->get("/pos/phones/correct/$sale")->assertOk()->assertSee($this->imei(2));
        $d = ['reason' => 'Wrong price', 'money' => 'account', 'request_key' => (string) Str::uuid()];
        $draft = DB::table('ra_phone_drafts');
        $to = $this->post("/pos/phones/correct/$sale", $d)->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');
        $this->assertSame(1, (clone $draft)->count());
        $row = (clone $draft)->first();
        $this->assertSame($sale, (int) $row->corrects_sale_id);
        $this->assertStringEndsWith("draft=$row->id", $to);
        $this->assertSame($to, $this->post("/pos/phones/correct/$sale", $d)->headers->get('Location'), 'pressed twice');
        $this->assertSame(1, (clone $draft)->count());
        $this->assertSame(2, DB::table('ra_serial_units')->where('status', 'in_stock')->count());
        $this->assertSame(-30000, $this->bal($c), 'what they paid waits on their account');
        $this->get($to)->assertOk()->assertSee('This corrects sale #'.$sale)->assertSee('First go');
        // Sold again at the right price: the money already paid covers it.
        $lines = [['s' => $this->imei(1), 'p' => '140'], ['s' => $this->imei(2), 'p' => '140']];
        $this->assertSame(30000, $this->getJson('/pos/phones/sale/owed?customer_id='.$c->ra_customer_id)->assertOk()->json('owed'));
        $this->postJson('/pos/phones/sale', $this->sale($lines, ['customer_id' => $c->ra_customer_id, 'expect' => 28000, 'use_credit' => true, 'expect_credit' => 28000, 'draft_id' => $row->id]))->assertOk();
        $this->assertSame(-2000, $this->bal($c));
        $this->assertSame(0, (clone $draft)->count());
        $this->assertSame(15000, (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->orderBy('id')->value('line_pence'), 'the first sale is as it was');
        $this->get("/pos/phones/correct/$sale")->assertOk()->assertSee('None of the phones');
        $this->actingAs($this->other)->post("/pos/phones/correct/$sale", ['request_key' => (string) Str::uuid()] + $d)->assertNotFound();
    }

    public function test_trade_in_of_many_devices_comes_off_the_sale_in_one_payment(): void
    {
        $this->stock(1, 1);
        $c = $this->add('Sam Swap');
        $row = fn ($n, $p) => ['type' => 'Phone', 'make' => 'Samsung', 'model' => 'Galaxy S21', 'capacity' => '128', 'grade' => 'B', 'colour' => 'Grey', 'imei' => $this->imei($n), 'purchase' => $p];
        $d = ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer' => 'Sam Swap · #'.$c->ra_customer_id, 'rows' => [$row(21, '60'), $row(22, '50'), ['type' => 'Phone']], 'then' => 'sale', 'declared' => '1'];
        $this->get('/pos/phones/trade-in')->assertOk()->assertSee('Sam Swap');
        $this->from('/pos/phones/trade-in')->post('/pos/phones/trade-in', ['rows' => [$row(21, '60'), $row(22, '')]] + $d)->assertSessionHasErrors('rows');
        $this->assertSame(1, DB::table('ra_phone_batches')->count());
        $this->post('/pos/phones/trade-in', $d)->assertSessionHasNoErrors()->assertRedirect(route('ra.phones.sale', ['branch' => $this->branch->id, 'customer' => $c->ra_customer_id]));
        $this->post('/pos/phones/trade-in', $d)->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('ra_phone_batches')->count());
        $this->assertSame(-11000, $this->bal($c));
        $this->assertSame(1, DB::table('ra_trade_accounts')->where('ra_customer_id', $c->ra_customer_id)->count());

        $s = $this->sale([['s' => $this->imei(1), 'p' => '150']], ['customer_id' => $c->ra_customer_id, 'pay' => 'cash', 'use_credit' => true, 'expect_credit' => 11000]);
        $this->postJson('/pos/phones/sale', ['expect_credit' => 9000] + $s)->assertUnprocessable();
        $url = $this->postJson('/pos/phones/sale', $s)->assertOk()->json('url');
        $this->assertSame($url, $this->postJson('/pos/phones/sale', $s)->assertOk()->json('url'), 'sent twice');
        $this->assertSame(0, $this->bal($c));
        $this->assertSame(4000, (int) DB::table('ra_payments')->where('ra_sale_id', $this->no($url))->where('method', 'cash')->sum('amount_pence'), 'only the difference was paid');
        $this->assertSame(0, (int) DB::table('ra_account_money')->selectRaw("SUM(CASE WHEN direction = 'in' THEN pence ELSE -pence END) as n")->value('n'), 'no till or bank moved');
        $this->assertSame(2, DB::table('ra_account_money')->count());

        $this->post('/pos/phones/trade-in', ['request_key' => (string) Str::uuid(), 'rows' => [$row(23, '70')], 'then' => 'pay', 'method' => 'bank'] + $d)->assertSessionHasNoErrors();
        $this->assertSame(0, $this->bal($c));

        // Somebody new, one phone to QC, and one sold back: the sale page opens with it. Sent twice, it is still one of each.
        $this->stock(2, 1);
        $k = ['request_key' => (string) Str::uuid(), 'customer' => 'Nina New', 'phone' => '07700900123', 'rows' => [$row(31, '40') + ['place' => 'qc'], $row(32, '30')], 'sell' => [['s' => $this->imei(2), 'n' => 'Phone', 'q' => 1, 'p' => '150']]] + $d;
        $this->post('/pos/phones/trade-in', array_diff_key($k, ['declared' => 1]))->assertSessionHasErrors('declared');
        $go = $this->post('/pos/phones/trade-in', $k)->assertSessionHasNoErrors()->headers->get('Location');
        $this->assertStringContainsString('draft=', $go);
        $this->get($go)->assertOk()->assertSee('Nina New')->assertSee($this->imei(2));
        $this->post('/pos/phones/trade-in', $k)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_customers')->where('name', 'Nina New')->count());
        $this->assertSame(['qc', 'in_stock'], DB::table('ra_serial_units')->whereIn('serial', [$this->imei(31), $this->imei(32)])->orderBy('id')->pluck('status')->all());
        $this->assertSame(1, DB::table('ra_phone_drafts')->count());
    }

    public function test_the_sellers_id_is_kept_privately_with_a_trade_in(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['ra_seller_id.shops' => (string) $this->shop]);
        $pic = fn () => \Illuminate\Http\UploadedFile::fake()->image('id.jpg', 900, 600);
        $files = fn () => count(\Illuminate\Support\Facades\Storage::disk('local')->allFiles('ra_seller_ids'));
        $this->actingAs($this->owner)->get('/pos/phones/trade-in')->assertOk()->assertSee('Keep pictures of their ID');
        $send = fn ($n, $more = []) => $this->post('/pos/phones/trade-in', $more + ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer' => 'Nina New', 'declared' => '1', 'then' => 'account', 'id_next' => '1',
            'rows' => [['type' => 'Phone', 'make' => 'Samsung', 'model' => 'Galaxy S21', 'capacity' => '128', 'grade' => 'B', 'colour' => 'Grey', 'imei' => $this->imei($n), 'purchase' => '40']]])->assertSessionHasNoErrors();
        $this->stock(3, 1); // a supplier's delivery, which has no seller to ask
        $to = $send(41)->headers->get('Location'); $this->assertStringContainsString('/pos/phones/trade-ins/', $to); $id = (int) DB::table('ra_phone_batches')->max('id'); $at = "/pos/phones/trade-ins/$id/seller";
        $this->get($at)->assertOk()->assertSee('Nina New')->assertSee('Front of the ID')->assertSee('Back of the ID');
        $this->get("/pos/phones/deliveries/$id")->assertOk()->assertSee($at, false);
        $this->postJson("$at/back", ['picture' => $pic()])->assertUnprocessable();
        $this->postJson("$at/told", ['ok' => true])->assertOk();
        foreach (['id', 'back', 'person'] as $k) $this->postJson("$at/$k", ['picture' => $pic()])->assertOk();
        $this->assertSame(3, $files());
        $this->assertSame('image/jpeg', $this->get("$at/back")->assertOk()->headers->get('Content-Type'));
        $this->get($at)->assertOk()->assertSee('See the back');
        $row = \App\Services\RaSellerIds::row($this->shop, $id, \App\Services\RaSellerIds::PHONES);
        $this->assertCount(1, \App\Services\RaSellerIds::openings($row));

        // The phone's page asks for the back too.
        $link = $this->postJson("$at/link")->assertOk()->json('url');
        $this->get($link)->assertOk()->assertSee('Back of the ID');

        // Other shops, other deliveries and shops without the feature see nothing.
        $this->get('/pos/bought-devices/'.$id.'/seller')->assertNotFound();
        $this->get('/pos/phones/trade-ins/'.DB::table('ra_phone_batches')->min('id').'/seller')->assertNotFound();
        $shop = (int) \App\Models\RaShop::create(['name' => 'Else', 'slug' => 'else', 'contact_email' => 'e@example.test', 'status' => 'approved'])->id;
        $them = \App\Models\User::forceCreate(['name' => 'E', 'email' => 'e@example.test', 'password' => bcrypt('x'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        config(['ra_seller_id.shops' => 'all', 'ra_phone_trade.shops' => 'all']);
        $this->actingAs($them)->get($at)->assertNotFound();
        $this->postJson("$at/link")->assertNotFound();

        // Rubbing out the customer takes the pictures away.
        $c = (int) DB::table('ra_customers')->where('name', 'Nina New')->value('id');
        \App\Services\RaSellerIds::wipeForCustomer($this->shop, $c, $this->owner->id);
        $this->assertSame(0, $files());
        config(['ra_seller_id.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/phones/trade-in')->assertOk()->assertDontSee('Keep pictures of their ID');
    }

    public function test_end_of_day_shows_what_was_taken_and_closes_the_till(): void
    {
        $till = (int) DB::table('ra_cash_sessions')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'opened_by' => $this->owner->id, 'status' => 'open', 'ledger_version' => 2, 'opening_pence' => 5000, 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->stock(1, 3);
        $this->sell(1, 0, ['pay' => 'cash']);
        // £150 paid on account settles this sale. It is counted once, as an account payment.
        $a = $this->add('Buyer');
        $this->sell(2, (int) $a->ra_customer_id);
        $this->pay($a, '150', 'in', ['method' => 'card', 'paid_on' => now('Europe/London')->toDateString()])->assertSessionHasNoErrors();
        $page = $this->get('/pos/phones/end-of-day')->assertOk()->assertSee('Count the drawer');
fwrite(STDERR, json_encode([DB::table('ra_cash_sessions')->get(), $page->viewData('open'), $page->viewData('can'), $page->viewData('expected')]));
        $rows = $page->viewData('rows');
        $this->assertSame([15000, 0, 0, 0], $rows['Cash']);
        $this->assertSame([0, 15000, 0, 0], $rows['Card']);
        $this->assertSame(20000, $page->viewData('expected'));

        $d = ['till' => $till, 'counted' => '199', 'envelope' => '150', 'note' => 'Quiet day', 'counts' => [2000 => 9, 1000 => 1, 500 => 1, 200 => 2]];
        $this->post('/pos/phones/end-of-day', ['envelope' => '200'] + $d)->assertSessionHasErrors('envelope');
        $this->post('/pos/phones/end-of-day', ['counted' => ''] + $d)->assertSessionHasErrors('counted');
        $this->actingAs($this->other)->post('/pos/phones/end-of-day', $d)->assertNotFound();
        $this->actingAs($this->owner)->post('/pos/phones/end-of-day', $d)->assertSessionHasNoErrors()->assertRedirect(route('ra.phones.day', ['branch' => $this->branch->id]));
        $s = DB::table('ra_cash_sessions')->first();
        $this->assertSame(['closed', 19900, -100], [$s->status, (int) $s->counted_pence, (int) $s->variance_pence]);
        $this->assertSame('Envelope £150.00, float left £49.00. Quiet day', $s->closing_notes);
        $this->post('/pos/phones/end-of-day', $d)->assertStatus(409);
        $this->get('/pos/phones/end-of-day')->assertOk()->assertSee('Quiet day')->assertDontSee('Count the drawer');
        $this->get('/pos/phones/end-of-day?day='.now('Europe/London')->subDay()->toDateString())->assertOk()->assertSee('No till was closed on this day.');
        $this->get('/pos/phones/activity')->assertOk()->assertSee('Show activity')->assertDontSee('Nothing in these dates');
    }

    public function test_laptop_details_order_from_a_file_and_named_printers(): void
    {
        $row = fn ($i, $ram) => ['type' => 'Laptop', 'make' => 'Apple', 'model' => 'MacBook Air', 'capacity' => '256', 'cpu' => 'M1', 'ram' => $ram, 'screen' => '13.3', 'year' => '2020', 'grade' => 'A', 'colour' => 'Grey', 'imei' => $i, 'purchase' => '400', 'sale' => '550'];
        PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, [$row('C02AAA111', '8'), $row('C02AAA222', '8GB'), $row('C02AAA333', '16')], ['received_on' => '2026-12-20', 'request_key' => (string) Str::uuid()]);
        $this->assertSame(['M1, 16GB memory, 13.3 inch, 2020', 'M1, 8GB memory, 13.3 inch, 2020'], DB::table('ra_phone_products')->orderBy('specs')->pluck('specs')->all());
        $this->actingAs($this->owner)->get('/pos/phones')->assertOk()->assertSee('16GB memory');

        $csv = \Illuminate\Http\UploadedFile::fake()->createWithContent('order.csv', "Make,Model,Capacity,Grade,Colour,Quantity,Price\nApple,iPhone 13,128GB,A,Blue,5,180\nApple,iPhone 14,128GB,A,Black,2,\n");
        $to = $this->post('/pos/phones/order', ['branch_id' => $this->branch->id, 'new_supplier' => 'North Supply', 'file' => $csv])->assertSessionHasNoErrors()->headers->get('Location');
        $id = $this->no($to);
        $this->assertSame([5, 2], DB::table('ra_purchase_order_lines')->where('ra_purchase_order_id', $id)->orderBy('id')->pluck('quantity')->map('intval')->all());
        $this->get($to)->assertOk()->assertSee('PDF for the supplier');
        $this->assertStringStartsWith('%PDF', $this->get("/pos/phones/order/$id/pdf")->assertOk()->getContent());
        $this->actingAs($this->other)->get("/pos/phones/order/$id/pdf")->assertNotFound();
        $bad = \Illuminate\Http\UploadedFile::fake()->createWithContent('order.csv', "Item,Quantity\nNo such thing,5\n");
        $this->actingAs($this->owner)->from('/pos/phones/reorder')->post('/pos/phones/order', ['branch_id' => $this->branch->id, 'new_supplier' => 'North Supply', 'file' => $bad])->assertSessionHasErrors('file');
        $this->assertSame(1, DB::table('ra_purchase_orders')->count());

        config(['ra_print_agent.enabled' => true]);
        $P = \App\Services\Printing\RaPrintAgent::class;
        [$a, $ka] = $P::issue($this->shop, (int) $this->branch->id, 'Counter', (int) $this->owner->id);
        [$b, $kb] = $P::issue($this->shop, (int) $this->branch->id, 'Back room', (int) $this->owner->id);
        $P::queue($this->shop, (int) $this->branch->id, 'test', 'for b', null, null, $b);
        $P::queue($this->shop, (int) $this->branch->id, 'test', 'for any', null);
        $this->assertSame(['for any'], array_column($P::claim($P::agentFromToken($ka)), 'text'));
        $this->assertSame(['for b'], array_column($P::claim($P::agentFromToken($kb)), 'text'));
        $P::queue($this->shop, (int) $this->branch->id, 'test', 'left over', null, null, $b);
        $P::revoke($this->shop, $b, (int) $this->owner->id);
        $this->assertContains('left over', array_column($P::claim($P::agentFromToken($ka)), 'text'));
        $this->stock(1, 1);
        $this->get('/pos/print-agent')->assertOk();
    }

    public function test_monthly_costs_visits_and_groups(): void
    {
        $this->stock(1, 2);
        $this->actingAs($this->owner);
        $this->post('/pos/accounts/monthly', ['name' => 'Rent', 'amount' => '900', 'day' => 1])->assertSessionHasNoErrors();
        $cost = DB::table('ra_monthly_costs')->first();
        $rent = Accounts::find($this->shop, (int) $cost->account_id);
        $m = now('Europe/London')->format('Y-m');
        foreach ([1, 2] as $x) $this->post('/pos/accounts/monthly/enter', ['month' => $m, 'pick' => [$cost->id]])->assertSessionHasNoErrors();
        $this->assertSame(-90000, $this->bal($rent));
        $this->assertSame(1, DB::table('ra_expenses')->whereNull('removed_at')->where('total_pence', 90000)->count());
        $this->get('/pos/accounts/monthly')->assertOk()->assertSee('Entered')->assertSee('£900.00');
        $this->pay($rent, '900', 'out')->assertSessionHasNoErrors();
        $this->assertSame(0, $this->bal($rent));
        $this->delete('/pos/accounts/entry/'.DB::table('ra_account_entries')->value('id'))->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('ra_expenses')->whereNull('removed_at')->count(), 'its expense went too');
        $this->assertSame(0, DB::table('ra_monthly_cost_posts')->count(), 'so it can be entered again');
        $this->actingAs($this->other)->delete("/pos/accounts/monthly/$cost->id")->assertNotFound();

        $c = $this->add('Corner Phones');
        $this->post("/pos/accounts/$c->id", ['name' => 'Corner Phones', 'whatsapp_group' => 'https://example.test/x'])->assertSessionHasErrors('whatsapp_group');
        $this->post("/pos/accounts/$c->id", ['name' => 'Corner Phones', 'phone' => '07700 900123', 'whatsapp_group' => 'https://chat.whatsapp.com/ABCDEFGHIJKLMNOPQRSTUV', 'visit_days' => 5])->assertSessionHasNoErrors();
        $sale = $this->sell(1, (int) $c->ra_customer_id);
        $this->get('/pos/accounts/visits')->assertOk()->assertDontSee('Corner Phones');
        DB::table('ra_sales')->where('id', $sale)->update(['created_at' => now()->subDays(6)]);
        $this->get('/pos/accounts/visits')->assertOk()->assertSee('Corner Phones')->assertSee('wa.me/447700900123');
        $k = (string) Str::uuid();
        $this->postJson("/pos/accounts/sales/$sale/group", ['request_key' => $k])->assertOk()->assertJsonPath('open', 'https://chat.whatsapp.com/ABCDEFGHIJKLMNOPQRSTUV');
        $this->get('/pos/accounts/sent')->assertOk()->assertSee('WhatsApp group opened');
        $this->actingAs($this->other)->postJson("/pos/accounts/sales/$sale/group", ['request_key' => $k])->assertNotFound();
    }

    public function test_questions_best_customers_and_checks(): void
    {
        $this->travelTo('2026-12-16 12:00:00');
        foreach (['Top 10 models this month' => ['total', 'model', '2026-12-01', '2026-12-16', 10], 'Profit by customer last month' => ['profit', 'customer', '2026-11-01', '2026-11-30', 0], 'how many sold by day this week' => ['items', 'day', '2026-12-14', '2026-12-16', 0], 'returns by grade in march' => ['returned', 'grade', '2026-03-01', '2026-03-31', 0], '' => ['total', 'model', '2026-11-17', '2026-12-16', 0]] as $q => $want) {
            $a = PhoneAsk::read($q);
            $this->assertSame($want, [$a['show'], $a['by'], $a['from'], $a['to'], $a['top']], $q);
        }
        $this->stock(1, 4);
        $c = $this->add('Corner Phones');
        $sale = $this->sell(1, (int) $c->ra_customer_id);
        $this->sell(2, (int) $c->ra_customer_id);
        $this->sell(3, 0, ['pay' => 'cash']);
        \App\Services\Phones\PhoneReturns::takeBack($this->owner, $this->shop, [(int) $this->branch->id], [$this->imei(1)], ['place' => 'in_stock', 'category' => 'other', 'reason' => 'Not wanted', 'money' => 'account', 'expect' => 15000, 'request_key' => (string) Str::uuid()]);
        $this->get('/pos/phones/ask?q='.urlencode('profit by customer today'))->assertOk()->assertSeeInOrder(['Corner Phones', '£50.00', 'Walk-in', '£50.00', 'Total', '£100.00']);
        $this->get('/pos/phones/ask?q='.urlencode('how many iPhone 13 by customer today only corner phones'))->assertOk()->assertSee('only Corner Phones');
        $this->get('/pos/phones/ask?q='.urlencode('iPhone sales by month this year'))->assertOk()->assertSee('only iphone')->assertSee('December 2026');
        $this->get('/pos/phones/ask?q='.urlencode('how many phones sold by day this week'))->assertOk()->assertDontSee(', only');
        $this->assertStringStartsWith('%PDF', $this->get('/pos/phones/ask?show=total&by=model&format=pdf')->assertOk()->getContent());
        $this->get('/pos/phones/ask?show=total&by=month&format=xlsx')->assertOk();
        $this->get('/pos/phones/activity?form=customers')->assertOk()->assertSeeInOrder(['Corner Phones', '2', '1', '£150.00', '£100.00', '£50.00']);

        $this->get('/pos/phones/checks')->assertOk()->assertSee('Everything adds up.');
        $p = DB::table('ra_serial_units')->where('serial', $this->imei(4))->value('ra_product_id');
        DB::table('ra_stocks')->where('ra_product_id', $p)->update(['quantity' => 9]);
        $page = $this->get('/pos/phones/checks')->assertOk()->assertSee('Count says 9, IMEIs say 2')->getContent();
        preg_match('/name="seen" value="(\w{64})"/', $page, $m);
        DB::table('ra_stocks')->where('ra_product_id', $p)->update(['quantity' => 8]);
        $this->from('/pos/phones/checks')->post('/pos/phones/checks', ['seen' => $m[1]])->assertSessionHasErrors('counts');
        DB::table('ra_stocks')->where('ra_product_id', $p)->update(['quantity' => 9]);
        $this->actingAs($this->other)->post('/pos/phones/checks', ['seen' => $m[1]])->assertSessionHasErrors('counts');
        $this->actingAs($this->owner)->post('/pos/phones/checks', ['seen' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame(2, (int) DB::table('ra_stocks')->where('ra_product_id', $p)->value('quantity'));
        $this->assertSame(-7, (int) DB::table('ra_stock_movements')->where('reason', 'count_correction')->value('quantity_change'));
    }

    public function test_the_owner_sets_the_rules_and_what_a_manager_may_do(): void
    {
        $this->stock(1, 3);
        $m = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $m->id]);
        $this->actingAs($m)->get('/pos/phones/activity')->assertOk();
        $this->get('/pos/phones/settings')->assertForbidden();
        $all = array_fill_keys(array_keys(PhoneRules::TICKS), '1');
        $d = ['note' => 'yes', 'place' => 'qc', 'return_place' => 'qc', 'pay' => 'bank', 'below_cost' => 'no', 'sale_type' => 'Back Market', 'visit_days' => 14, 'menu' => 'usual'];
        $this->post('/pos/phones/settings', $d)->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/phones/settings', $d + ['may' => [$m->id => array_diff_key($all, ['reports' => 1, 'accounts' => 1, 'correct' => 1, 'prices' => 1])]])->assertSessionHasNoErrors();
        $this->get('/pos/phones/settings')->assertOk()->assertSee('Person mia');
        $this->actingAs($m)->get('/pos/phones/activity')->assertForbidden();
        foreach (['/pos/phones/ask', '/pos/accounts', '/pos/accounts/monthly', '/pos/accounts/visits'] as $u) $this->get($u)->assertForbidden();
        foreach (['/pos/accounts/sales', '/pos/phones/checks', '/pos/phones/returns', '/pos/phones/sale'] as $u) $this->get($u)->assertOk();
        $this->get('/pos/phones')->assertDontSee('/pos/phones/activity', false);
        $this->postJson('/pos/phones/unit/1', ['what' => 'sale', 'value' => '1'])->assertForbidden();
        $this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']]))->assertUnprocessable()->assertJsonValidationErrors('note');
        $this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '90']], ['note' => 'x', 'expect' => 9000]))->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']], ['note' => 'x', 'pay' => 'card', 'sold_on' => now()->subDays(2)->format('Y-m-d')]))->assertUnprocessable()->assertJsonValidationErrors('sold_on');
        $this->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(1), 'p' => '150']], ['note' => 'x']))->assertOk();
        $this->actingAs($this->owner)->postJson('/pos/phones/sale', $this->sale([['s' => $this->imei(2), 'p' => '90']], ['note' => 'x', 'expect' => 9000]))->assertOk();
        $this->get('/pos/phones/activity')->assertOk();
        config(['ra_phone_trade.shops' => '0']);
        foreach (['/pos/phones/ask', '/pos/phones/settings', '/pos/phones/trade-in', '/pos/phones/drafts', '/pos/accounts/monthly'] as $u) $this->get($u)->assertNotFound();
    }
}
