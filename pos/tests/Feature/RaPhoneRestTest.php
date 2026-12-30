<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneAsk, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The last screens from the phone trader's old till: labels by themselves, full addresses, account types, dates on what is owed, money in and out, trade-ins with accessories and ID, counting without a till. Made-up people and numbers. */
class RaPhoneRestTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "rest-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "rest-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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

    // ---------------------------------------------------------------- accounts

    public function test_an_account_has_a_mobile_and_a_full_address(): void
    {
        $where = ['address_1' => 'Unit 4', 'address_2' => '9 Sample Road', 'city' => 'Testtown', 'postcode' => 'te1 1st', 'country' => 'United Kingdom'];
        $a = $this->add('Full Address Ltd', 'customer', ['phone' => '0161 496 0000', 'mobile' => '07700 900001'] + $where);
        $this->assertSame(['0161 496 0000', '07700 900001', 'TE1 1ST'], [$a->phone, $a->mobile, $a->postcode]);
        $this->assertSame('Unit 4, 9 Sample Road, Testtown, TE1 1ST, United Kingdom', DB::table('ra_customers')->where('id', $a->ra_customer_id)->value('address'));
        $this->get("/pos/accounts/$a->id")->assertOk()->assertSee('value="9 Sample Road"', false)->assertSee('value="07700 900001"', false);
        // Changed as a whole on the customer page: the boxes show that, not the old lines.
        DB::table('ra_customers')->where('id', $a->ra_customer_id)->update(['address' => '2 New Street']);
        $this->get("/pos/accounts/$a->id")->assertOk()->assertSee('value="2 New Street"', false)->assertDontSee('value="9 Sample Road"', false);
        // A screen that knows nothing about the new boxes leaves the mobile alone.
        $this->post("/pos/accounts/$a->id", ['name' => 'Full Address Ltd', 'phone' => '0161 496 0000', 'address' => '2 New Street'])->assertSessionHasNoErrors();
        $this->assertSame('07700 900001', DB::table('ra_trade_accounts')->where('id', $a->id)->value('mobile'));
        $this->actingAs($this->other)->post("/pos/accounts/$a->id", ['name' => 'Taken'])->assertNotFound();
        // Rubbing out the customer takes the mobile and address too.
        $this->actingAs($this->owner);
        $src = file_get_contents(app_path('Services/RaCustomerErasure.php'));
        foreach (array_merge(['mobile'], array_keys(Accounts::ADDRESS)) as $c) $this->assertStringContainsString("'$c'", $src);

        $csv = \Illuminate\Http\UploadedFile::fake()->createWithContent('a.csv', "Name,Type,Mobile,Phone,Address line 1,City,Postcode,Balance\nExample One,Customer,07700 900002,0161 496 0002,5 Test Lane,Testtown,TE2 2ST,10\nOwner money,Capital,,,,,,-500\n");
        $this->post('/pos/accounts/import/check', ['file' => $csv, 'entry_on' => '2026-12-01'])->assertOk()->assertSee('Example One')->assertSee('Capital');
        $rows = Accounts::fromFile($this->shop, ['Name', 'Mobile', 'Phone', 'Address', 'City'], [['Two Numbers', '07700 900003', '0161 496 0003', '6 Test Lane', 'Testtown']]);
        $this->assertSame(['0161 496 0003', '07700 900003', '6 Test Lane'], [$rows[0]['phone'], $rows[0]['mobile'], $rows[0]['address_1']]);
        $rows = Accounts::fromFile($this->shop, ['Name', 'Mobile'], [['One Number', '07700 900004']]);
        $this->assertSame('07700 900004', $rows[0]['phone']);
        $this->assertArrayNotHasKey('mobile', $rows[0]);
    }

    public function test_income_capital_and_liability_accounts_keep_the_trial_balance_level(): void
    {
        $bank = $this->add('Main bank', 'bank');
        $this->get('/pos/accounts/new')->assertOk()->assertSee('Income')->assertSee('Capital')->assertSee('Liability');
        foreach (['income' => '40', 'capital' => '500', 'liability' => '75'] as $kind => $amount) {
            $a = $this->add("Test $kind", $kind);
            $this->pay($a, $amount, 'in', ['bank_account_id' => $bank->id])->assertSessionHasNoErrors();
            $this->assertSame(-100 * (int) $amount, $this->bal($a));
            $this->get("/pos/accounts?show=$kind")->assertOk()->assertSee("Test $kind")->assertDontSee('Test other');
        }
        // Only the loan is owed to somebody: income was earned, and capital is the owner's own.
        $this->assertSame([0, 7500], [$this->get('/pos/accounts')->viewData('owed'), $this->get('/pos/accounts')->viewData('owe')]);
        $this->get('/pos/accounts?show=we_owe')->assertSee('Test liability')->assertDontSee('Test capital')->assertDontSee('Test income');
        $this->assertSame(61500, $this->bal($bank));
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)));
        $this->post('/pos/accounts/new', ['name' => 'x', 'kind' => 'nonsense'])->assertSessionHasErrors('kind');
    }

    public function test_dates_on_what_is_owed_agree_with_every_statement(): void
    {
        $this->travelTo('2026-12-10 12:00:00');
        $this->stock(1, 6);
        $a = $this->add('Dated Buyer'); $bank = $this->add('Main bank', 'bank'); $s = Accounts::query($this->shop)->where('a.kind', 'supplier')->first();
        DB::table('ra_phone_batches')->update(['received_on' => '2026-12-05']);
        $this->sell(1, (int) $a->ra_customer_id);
        $this->travelTo('2026-12-15 12:00:00');
        $this->pay($a, '200', 'in', ['bank_account_id' => $bank->id, 'paid_on' => '2026-12-12'])->assertSessionHasNoErrors(); // 150 on the sale, 50 in advance
        $this->pay($s, '120', 'out', ['bank_account_id' => $bank->id, 'paid_on' => '2026-12-14'])->assertSessionHasNoErrors();
        $this->travelTo('2026-12-20 12:00:00');
        $this->sell(2, (int) $a->ra_customer_id);
        $this->post("/pos/accounts/$a->id/use")->assertSessionHasNoErrors();
        $this->post("/pos/accounts/$a->id/entry", ['kind' => 'opening', 'way' => 'owe_us', 'amount' => '30', 'entry_on' => '2026-12-01', 'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->post("/pos/accounts/$a->id/entry", ['kind' => 'journal', 'way' => 'we_owe', 'amount' => '7', 'other_id' => $s->id, 'entry_on' => '2026-12-18', 'request_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
        $this->sell(3, 0, ['pay' => 'bank', 'bank_account_id' => $bank->id]);

        foreach ([[null, null], [null, '2026-12-11'], ['2026-12-11', '2026-12-14'], ['2026-12-12', '2026-12-12'], ['2026-12-13', null], ['2026-12-20', '2026-12-20']] as [$from, $to]) {
            $got = Accounts::between($this->shop, $from, $to);
            foreach (Accounts::query($this->shop)->get() as $x) {
                $before = $end = 0;
                foreach (Accounts::lines($this->shop, $x) as $l) { $on = substr((string) $l[0], 0, 10); if ($from && $on < $from) $before = $l[7]; if (!$to || $on <= $to) $end = $l[7]; }
                $g = $got[(int) $x->id] ?? [0, 0, 0];
                $this->assertSame([$before, $end], [$g[0], $g[0] + $g[1] - $g[2]], "$x->name from $from to $to");
            }
        }
        $this->assertSame([18000, 0, 20000], Accounts::between($this->shop, '2026-12-11', '2026-12-14')[(int) $a->id]);
        $page = $this->get('/pos/accounts?show=owe_us&to=2026-12-11')->assertOk()->assertSee('Balance on 11 Dec 2026')->assertSee('Dated Buyer');
        $this->assertSame(18000, (int) $page->viewData('sum')['balance']);
        $this->get('/pos/accounts?show=owe_us&to=2026-12-14')->assertOk()->assertDontSee('>Dated Buyer</a>', false);
        $this->get('/pos/accounts?show=we_owe&from=2026-12-01&to=2026-12-14')->assertOk()->assertSee('North Supply');
        $this->get('/pos/accounts?from=2026-12-14&to=2026-12-01')->assertSessionHasErrors('to');
    }

    public function test_money_in_and_out_counts_each_payment_once(): void
    {
        $this->travelTo('2026-11-20 12:00:00');
        $this->stock(1, 4);
        $a = $this->add('Paying Buyer'); $w = $this->add('Weekend Help', 'staff');
        $this->sell(1, 0, ['pay' => 'card']);
        $this->travelTo('2026-12-20 12:00:00');
        $this->sell(2, (int) $a->ra_customer_id);
        $this->pay($a, '200')->assertSessionHasNoErrors();
        $this->pay($w, '80', 'out', ['method' => 'cash'])->assertSessionHasNoErrors();
        $page = $this->get('/pos/accounts/dashboard?from=2026-11-01&to=2026-12-31')->assertOk()->assertSee('Sales and refunds')->assertSee('Nov 2026');
        $this->assertSame([['Sales and refunds', 15000, 0], ['Customers', 20000, 0], ['Staff', 0, 8000]], array_values($page->viewData('kinds')));
        $this->assertSame([['Nov 2026', 15000, 0], ['Dec 2026', 20000, 8000]], $page->viewData('months'));
        $this->get('/pos/accounts/dashboard?format=xlsx')->assertOk();
        $theirs = $this->actingAs($this->other)->get('/pos/accounts/dashboard')->assertOk()->assertDontSee('Weekend Help');
        $this->assertSame(0, array_sum(array_map(fn ($x) => $x[1] + $x[2], $theirs->viewData('kinds'))));
        $m = $this->person('mo', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $m->id]);
        DB::table('ra_phone_people')->insert(['ra_shop_id' => $this->shop, 'user_id' => $m->id, 'off' => '["accounts"]', 'updated_by' => $this->owner->id, 'updated_at' => now()]);
        $this->actingAs($m)->get('/pos/accounts/dashboard')->assertForbidden();
        config(['ra_phone_trade.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/accounts/dashboard')->assertNotFound();
    }

    // ---------------------------------------------------------------- trade-ins, deliveries and labels

    private function tradeIn(array $d = [], ?User $who = null)
    {
        return $this->actingAs($who ?? $this->owner)->post('/pos/phones/trade-in', $d + ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'customer' => 'Nora Sample', 'phone' => '07700 900111', 'then' => 'account', 'declared' => 1,
            'rows' => [['imei' => $this->imei(50), 'type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 12', 'purchase' => '90', 'sale' => '140', 'place' => 'in_stock']]]);
    }

    private function product(string $name, int $shop, int $serial = 0): int
    {
        return (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => $name, 'sku' => Str::random(8), 'category' => 'Accessories', 'price_pence' => 1000, 'cost_pence' => 300, 'vat_bps' => 0, 'serialized' => $serial, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_trade_in_takes_accessories_and_can_go_to_a_technician(): void
    {
        $case = $this->product('Clear case', $this->shop); $theirs = $this->product('Their case', (int) $this->other->ra_shop_id);
        $this->actingAs($this->owner)->get('/pos/phones/trade-in')->assertOk()->assertSee('A technician')->assertSee('Clear case')->assertDontSee('Their case');
        $phone = ['imei' => $this->imei(51), 'type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 12', 'purchase' => '90', 'sale' => '140', 'place' => 'technician', 'tech' => (string) $this->owner->id];
        $d = ['request_key' => (string) Str::uuid(), 'rows' => [$phone], 'items' => [['n' => "Clear case · #$case", 'q' => '3', 'p' => '2', 's' => ''], ['n' => 'Fast charger', 'q' => '2', 'p' => '4.50', 's' => '12']]];
        // Somebody from another shop, or nobody, is not a technician here; another shop's product is not ours. Nothing is saved.
        foreach ([(string) $this->other->id, ''] as $bad) $this->tradeIn(['rows' => [['tech' => $bad] + $phone]])->assertSessionHasErrors('rows');
        $this->tradeIn(['items' => [['n' => "Their case · #$theirs", 'q' => '1', 'p' => '1']]])->assertSessionHasErrors('items');
        $this->tradeIn(['items' => [['n' => 'No price', 'q' => '1', 'p' => '']]])->assertSessionHasErrors('items');
        $this->assertSame(0, DB::table('ra_phone_batches')->count());
        $this->tradeIn($d)->assertSessionHasNoErrors()->assertSessionHas('print_units');
        $this->tradeIn($d)->assertSessionHasNoErrors(); // pressed twice
        $b = DB::table('ra_phone_batches')->sole();
        $this->assertSame([1, 5, 10500, 1], [(int) $b->unit_count, (int) $b->other_count, (int) $b->cost_pence, (int) $b->trade_in]);
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $case)->value('quantity'));
        $new = DB::table('ra_products')->where('name', 'Fast charger')->sole();
        $this->assertSame([1200, 450, 2], [(int) $new->price_pence, (int) $new->cost_pence, (int) DB::table('ra_stocks')->where('ra_product_id', $new->id)->value('quantity')]);
        $u = DB::table('ra_serial_units')->where('serial', $this->imei(51))->sole();
        $this->assertSame(['technician', (int) $this->owner->id], [$u->status, (int) DB::table('ra_unit_details')->where('ra_serial_unit_id', $u->id)->value('technician_id')]);
        $a = Accounts::query($this->shop)->where('a.name', 'Nora Sample')->first();
        $this->assertSame(-10500, $this->bal($a), 'they are owed for the accessories too');
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)));
        $this->get("/pos/phones/deliveries/$b->id")->assertOk()->assertSee('Fast charger');

        // Accessories alone, with nothing else.
        $this->tradeIn(['rows' => null, 'items' => [['n' => 'fast CHARGER', 'q' => '1', 'p' => '4']]])->assertSessionHasNoErrors()->assertSessionHas('message', fn ($m) => str_starts_with($m, '1 accessory is in stock.'));
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $new->id)->value('quantity'));
        $this->tradeIn(['rows' => null])->assertSessionHasErrors('rows');

        $this->get('/pos/phones/trade-ins')->assertOk()->assertSee('Nora Sample')->assertSee('07700 900111');
        $this->stock(60, 1);
        $this->assertCount(2, $this->get('/pos/phones/trade-ins')->viewData('list')->items(), 'a supplier delivery is not a trade-in');
        $this->get('/pos/phones/trade-ins?from=2020-01-01&to=2020-01-02')->assertOk()->assertDontSee('Nora Sample');
        $this->actingAs($this->other)->get('/pos/phones/trade-ins')->assertOk()->assertDontSee('Nora Sample');
        $this->actingAs($this->person('till', 'retail', $this->shop))->get('/pos/phones/trade-ins')->assertForbidden();
    }

    public function test_the_sellers_id_and_signature_are_taken_before_confirm(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        config(['ra_seller_id.shops' => 'all']);
        $files = fn () => count(\Illuminate\Support\Facades\Storage::disk('local')->allFiles('ra_seller_ids'));
        $pic = fn () => ['picture' => \Illuminate\Http\UploadedFile::fake()->image('id.jpg', 600, 400)];
        $png = function () { ob_start(); imagepng(imagecreatetruecolor(40, 20)); return 'data:image/png;base64,'.base64_encode(ob_get_clean()); };
        $key = (string) Str::uuid(); $at = "/pos/phones/trade-ins/new/$key/seller";
        $this->actingAs($this->owner)->get('/pos/phones/trade-in')->assertOk()->assertSee('Keep pictures of their ID')->assertSee('The seller can sign here');
        $this->post("$at/id", $pic(), ['Accept' => 'application/json'])->assertStatus(422); // told first
        $this->postJson("$at/told", ['signature' => $png()])->assertOk();
        $this->post("$at/id", $pic(), ['Accept' => 'application/json'])->assertOk();
        // By phone, with the back of the ID too.
        $url = $this->postJson("$at/link")->assertOk()->json('url');
        $this->get($url)->assertOk()->assertSee('Back of the ID');
        $this->post("$url/back", $pic(), ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(3, $files());
        // Nobody else can go on with it, in this shop or another.
        $m = $this->person('m2', 'manager', $this->shop);
        $this->actingAs($m)->getJson("$at/state")->assertNotFound();
        $this->actingAs($this->other)->getJson("$at/state")->assertNotFound();
        $this->actingAs($this->person('t2', 'retail', $this->shop))->getJson("$at/state")->assertForbidden();
        // A mistake on the form leaves the pictures where they are.
        $this->tradeIn(['request_key' => $key, 'id_next' => 1, 'rows' => [['imei' => 'x', 'type' => 'Phone', 'make' => 'Apple', 'model' => 'X', 'purchase' => '1']]])->assertSessionHasErrors('rows');
        $this->assertSame(3, $files());
        $to = $this->tradeIn(['request_key' => $key, 'id_next' => 1])->assertSessionHasNoErrors()->headers->get('Location');
        $this->assertStringContainsString('/pos/accounts/', $to, 'nothing left to ask for');
        $b = (int) DB::table('ra_phone_batches')->value('id');
        $row = DB::table('ra_seller_ids')->sole();
        $this->assertSame([$b, null, null, 'signed'], [(int) $row->ra_phone_batch_id, $row->pending_key, $row->link_hash, $row->notice_how]);
        $this->get("/pos/phones/trade-ins/$b/seller")->assertOk()->assertSee('See the signature');
        $this->get($url)->assertStatus(410);
        $this->postJson("$at/told", ['ok' => true])->assertStatus(409);
        $this->get('/pos/phones/trade-ins')->assertSee('Kept, signed');

        // Taken, then the tick was removed: gone. Never confirmed: gone after a day.
        $key = (string) Str::uuid(); $at = "/pos/phones/trade-ins/new/$key/seller";
        $this->postJson("$at/told", ['signature' => $png()])->assertOk();
        $this->tradeIn(['request_key' => $key, 'rows' => [['imei' => $this->imei(52), 'type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 12', 'purchase' => '90']]])->assertSessionHasNoErrors();
        $this->assertSame([1, 3], [DB::table('ra_seller_ids')->count(), $files()]);
        $this->postJson('/pos/phones/trade-ins/new/'.Str::uuid().'/seller/told', ['signature' => $png()])->assertOk();
        \App\Services\RaSellerIds::tidy(); $this->assertSame(4, $files());
        $this->travel(25)->hours(); \App\Services\RaSellerIds::tidy();
        $this->assertSame([1, 3], [DB::table('ra_seller_ids')->count(), $files()]);
        config(['ra_seller_id.shops' => '0']);
        $this->get('/pos/phones/trade-in')->assertOk()->assertDontSee('Keep pictures of their ID');
    }

    public function test_a_delivery_notes_its_accessories_and_prints_its_labels(): void
    {
        $this->actingAs($this->owner)->get('/pos/phones/add')->assertOk()->assertSee('Other accessories, only noted');
        $form = ['branch_id' => $this->branch->id, 'received_on' => now()->toDateString(), 'other' => '12', 'new_supplier' => 'Box Supply'];
        $key = $this->post('/pos/phones/add/check', $form + ['how' => 'type', 'imeis' => $this->imei(70)."\n".$this->imei(71), 'same' => ['type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 11', 'purchase' => '50']])->assertOk()->viewData('key');
        $to = $this->post('/pos/phones/add', $form + ['key' => $key])->assertSessionHasNoErrors()->headers->get('Location');
        $ids = DB::table('ra_serial_units')->orderBy('id')->pluck('id')->implode(',');
        $this->get($to)->assertOk()->assertSee("raPrintLabels(\"units\",\"$ids\")", false);
        $this->get($to)->assertOk()->assertDontSee("raPrintLabels(\"units\"", false); // once
        $b = DB::table('ra_phone_batches')->sole();
        $this->assertSame([12, 10000], [(int) $b->other_count, (int) $b->cost_pence]);
        $this->post("/pos/phones/deliveries/$b->id", ['received_on' => now()->toDateString(), 'supplier_id' => $b->ra_po_supplier_id, 'other' => '9'])->assertSessionHasNoErrors();
        $this->assertSame(9, (int) DB::table('ra_phone_batches')->value('other_count'));
        // The owner can switch the labels off.
        PhoneRules::save($this->shop, (int) $this->owner->id, ['labels' => 'no'] + PhoneRules::shop($this->shop), []);
        $this->get('/pos/phones')->assertOk()->assertDontSee('ph-print-units');
    }

    public function test_repairs_are_booked_with_a_name_and_a_mobile_and_print_labels(): void
    {
        $this->actingAs($this->owner)->get('/pos/phones/repairs/new')->assertOk()->assertSee('id="c-q"', false)->assertSee('<label for="c-p">Mobile</label>', false);
        $url = $this->postJson('/pos/phones/repairs/new', ['branch_id' => $this->branch->id, 'name' => 'Rita Example', 'phone' => '07700 900222', 'request_key' => (string) Str::uuid(), 'items' => [['make' => 'Apple', 'model' => 'iPhone 11', 'fault' => 'Screen'], ['make' => 'Apple', 'model' => 'iPhone 12', 'fault' => 'Battery']]])->assertOk()->json('url');
        $ids = DB::table('ra_repairs')->orderBy('id')->pluck('id')->implode(',');
        $this->get($url)->assertOk()->assertSee("raPrintLabels(\"repairs\",\"$ids\")", false);
        $this->assertSame('07700 900222', DB::table('ra_customers')->where('name', 'Rita Example')->value('phone'));
    }

    // ---------------------------------------------------------------- end of day

    public function test_the_drawer_can_be_counted_without_a_till(): void
    {
        $this->stock(80, 3); $this->sell(80, 0, ['pay' => 'cash']);
        $day = now('Europe/London')->toDateString(); $key = (string) Str::uuid();
        $page = $this->get('/pos/phones/end-of-day')->assertOk()->assertSee('Count the drawer')->assertSee('Save the count')->assertDontSee('Save and close the till');
        $this->assertStringStartsWith('https://wa.me/?text=', $page->viewData('whatsapp'));
        $this->assertStringContainsString('Cash: £150.00', rawurldecode($page->viewData('whatsapp')));
        $d = ['branch_id' => $this->branch->id, 'day' => $day, 'counted' => '148', 'envelope' => '100', 'counts' => [2000 => 7], 'request_key' => $key];
        $this->post('/pos/phones/end-of-day/count', ['envelope' => '200', 'request_key' => (string) Str::uuid()] + $d)->assertSessionHasErrors('envelope');
        $this->post('/pos/phones/end-of-day/count', $d)->assertSessionHasNoErrors(); $this->post('/pos/phones/end-of-day/count', $d)->assertSessionHasNoErrors();
        $c = DB::table('ra_day_counts')->sole();
        $this->assertSame([14800, 15000, 10000], [(int) $c->counted_pence, (int) $c->expected_pence, (int) $c->envelope_pence]);
        $this->get('/pos/phones/end-of-day')->assertSee('difference -£2.00')->assertSee('float left £48.00');
        $this->assertStringContainsString('Cash counted £148.00', rawurldecode($this->get('/pos/phones/end-of-day')->viewData('whatsapp')));
        // Another shop's branch, a tomorrow, and somebody at the till are all refused.
        $this->actingAs($this->other)->post('/pos/phones/end-of-day/count', ['request_key' => (string) Str::uuid()] + $d)->assertForbidden();
        $this->actingAs($this->owner)->post('/pos/phones/end-of-day/count', ['day' => now()->addDays(2)->toDateString(), 'request_key' => (string) Str::uuid()] + $d)->assertSessionHasErrors('day');
        $this->actingAs($this->person('t3', 'retail', $this->shop))->post('/pos/phones/end-of-day/count', ['request_key' => (string) Str::uuid()] + $d)->assertForbidden();
        // With a till open, the count belongs to the till.
        DB::table('ra_cash_sessions')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'opened_by' => $this->owner->id, 'opening_pence' => 0, 'status' => 'open', 'ledger_version' => 2, 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->post('/pos/phones/end-of-day/count', ['request_key' => (string) Str::uuid()] + $d)->assertSessionHasErrors('counted');
        $this->assertSame(1, DB::table('ra_day_counts')->count());
    }

    public function test_breaks_show_when_they_were_for_phone_traders_only(): void
    {
        $H = app(\App\Services\RaStaffHours::class);
        $plain = $this->shop('three')[0];
        foreach ([$this->owner, $plain] as $u) {
            $this->travelTo('2026-12-15 09:00:00'); $H->clock($u, 'in', null, (int) $u->id);
            $this->travelTo('2026-12-15 12:00:00'); $H->clock($u, 'break', null, (int) $u->id);
            $this->travelTo('2026-12-15 12:30:00'); $H->clock($u, 'back', null, (int) $u->id);
            $this->travelTo('2026-12-15 17:00:00'); $s = $H->clock($u, 'out', null, (int) $u->id);
            $this->assertSame(1800, (int) $s->break_seconds);
        }
        $this->assertSame([$this->shop], DB::table('ra_staff_shift_breaks')->pluck('ra_shop_id')->map(fn ($x) => (int) $x)->all());
        $on = $H::enabled($this->shop);
        if ($on) $this->actingAs($this->owner)->get('/pos/phones/end-of-day?day=2026-12-15')->assertOk()->assertSee('12:00 to 12:30');
        // Typed with times on a missed shift.
        $id = $H->saveShift($this->owner, null, ['user_id' => $this->owner->id, 'branch_id' => $this->branch->id, 'start' => '2026-12-14T22:00', 'end' => '2026-12-15T04:00', 'break_from' => '00:15', 'break_to' => '01:00', 'reason' => 'Late night']);
        $this->assertSame([2700, '2026-12-15 00:15:00'], [(int) DB::table('ra_staff_shifts')->where('id', $id)->value('break_seconds'), substr((string) DB::table('ra_staff_shift_breaks')->where('ra_staff_shift_id', $id)->value('started_at'), 0, 19)]);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $H->saveShift($this->owner, null, ['user_id' => $this->owner->id, 'branch_id' => $this->branch->id, 'start' => '2026-12-13T09:00', 'end' => '2026-12-13T12:00', 'break_from' => '13:00', 'break_to' => '13:30', 'reason' => 'Wrong']);
    }

    // ---------------------------------------------------------------- selling, and everybody else

    public function test_the_sale_shows_places_rupees_and_the_shops_own_first_sale_type(): void
    {
        $this->stock(90, 1);
        $this->actingAs($this->owner)->get('/pos/phones/sale')->assertOk()->assertSee('Location')->assertSee('Pakistani rupees');
        $row = $this->postJson('/pos/phones/sale/find', ['branch_id' => $this->branch->id, 'q' => $this->imei(90)])->assertOk()->json('rows.0');
        $this->assertArrayHasKey('at', $row);
        PhoneRules::save($this->shop, (int) $this->owner->id, ['sale_type' => 'Back Market'] + PhoneRules::shop($this->shop), []);
        $this->assertSame('Back Market', PhoneRules::shop($this->shop)['sale_type']);
        $this->assertSame('Wholesale', PhoneRules::shop((int) $this->other->ra_shop_id)['sale_type']);
    }

    /** The words in a downloaded Excel file. */
    private function sheet(string $url): string
    {
        $f = tempnam(sys_get_temp_dir(), 'sheet'); $r = $this->get($url)->assertOk()->baseResponse;
        file_put_contents($f, $r instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? \Illuminate\Testing\TestResponse::fromBaseResponse($r)->streamedContent() : $r->getContent());
        $z = new \ZipArchive; $this->assertTrue($z->open($f) === true); $out = '';
        for ($i = 0; $i < $z->numFiles; $i++) if (preg_match('/sharedStrings|sheet\d/', $z->getNameIndex($i))) $out .= strip_tags(str_replace('<', ' <', $z->getFromIndex($i)));
        $z->close(); unlink($f);
        return $out;
    }

    public function test_costs_places_days_averages_and_sheets_show_the_right_figures(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $d = $this->stock(1, 3); $a = $this->add('Sheet Buyer');
        $this->postJson('/pos/phones/sale/find', ['branch_id' => $this->branch->id, 'q' => $this->imei(1)])->assertJsonPath('rows.0.cost', 10000);
        $unit = DB::table('ra_serial_units')->where('serial', $this->imei(1))->value('id');
        DB::table('ra_unit_details')->where('ra_serial_unit_id', $unit)->update(['purchase_pence' => 13000]);
        $this->get("/pos/phones/deliveries/$d->id")->assertOk()->assertSeeInOrder(['Average purchase', '£110.00']);
        $this->post('/pos/phones/move', ['imeis' => $this->imei(1), 'to' => 'qc'])->assertSessionHasNoErrors();
        $this->travelTo('2026-12-25 10:00:00');
        $this->get('/pos/phones/moves')->assertOk()->assertSeeInOrder(['Stock to QC', $this->imei(1), 'Person one']);
        $this->get('/pos/phones?place=qc')->assertOk()->assertSeeInOrder(['Days here', '20 Dec 26', 'QC', '>5<', $this->imei(1)], false);
        $buyers = $this->sheet('/pos/phones/list?format=buyers');
        $this->assertStringContainsString('iPhone 13', $buyers);
        $this->assertStringNotContainsString('130', $buyers, 'never a cost');
        $sale = $this->sell(2, (int) $a->ra_customer_id);
        $this->assertStringContainsString($this->imei(2), $this->sheet("/pos/accounts/sales/$sale/excel"));
    }

    // ---------------------------------------------------------------- the shop's own rules and papers

    private const RULES = ['note' => 'no', 'place' => 'in_stock', 'return_place' => 'in_stock', 'pay' => 'cash', 'below_cost' => 'yes', 'sale_type' => 'Wholesale', 'visit_days' => 30, 'menu' => 'trade'];

    private function rules(array $d)
    {
        return $this->actingAs($this->owner)->post('/pos/phones/settings', $d + self::RULES);
    }

    private function read(string $pdf): string
    {
        $out = '';
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
        foreach ($m[1] as $x) $out .= str_starts_with($x, "\xFF\xD8") ? '[picture]' : stripslashes((string) @gzuncompress($x));
        return mb_convert_encoding($out, 'UTF-8', 'Windows-1252');
    }

    private function agree(object $a): int
    {
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)), 'the trial balance balances');
        // For every date at once, the dated one says the same as the full one.
        $line = fn (array $rows) => collect($rows)->where(0, '!=', 'Accounts')->mapWithKeys(fn ($r) => [$r[1] => $r[2]])->sortKeys()->all();
        $this->assertSame($line(Accounts::trial($this->shop)), $line(Accounts::trialBetween($this->shop, '2001-01-01', '2090-01-01')));
        return $this->bal($a);
    }

    public function test_the_owners_new_rules_change_the_screens(): void
    {
        $a = $this->add('Harbour Mobiles');
        $this->product('Clear case', $this->shop); $id = $this->product('Clear case long', $this->shop);
        foreach (DB::table('ra_products')->pluck('id') as $p) DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $p, 'quantity' => 4, 'created_at' => now(), 'updated_at' => now()]);
        $find = fn (string $q) => $this->actingAs($this->owner)->postJson('/pos/phones/sale/find', ['q' => $q, 'branch_id' => $this->branch->id])->assertOk()->json('rows');
        $this->assertCount(2, $find(';clear case'));
        $this->get('/pos/phones/add')->assertOk()->assertDontSee('Show purchase prices');
        $this->rules(['return_place' => 'unprocessed', 'trade_place' => 'unprocessed', 'hide_cost' => 'yes', 'exact' => 'yes', 'parts' => 'yes', 'receipt_customer' => 'no', 'country' => 'United Kingdom', 'customer' => 'Harbour Mobiles · #'.$a->ra_customer_id])->assertSessionHasNoErrors();
        $this->get('/pos/phones/settings')->assertOk()->assertSee('Trade-ins go to')->assertSee('Harbour Mobiles');
        $this->assertCount(1, $find(';Clear case'));
        $this->assertCount(0, $find(';clear'));
        $this->get('/pos/phones/add')->assertOk()->assertSee('Show purchase prices');
        $this->get('/pos/accounts/new')->assertOk()->assertSee('value="United Kingdom"', false);
        $this->get('/pos/phones/sale')->assertOk()->assertSee('value="Harbour Mobiles · #'.$a->ra_customer_id.'"', false);
        $this->get('/pos/phones/returns/new/customer')->assertOk()->assertSee('<option value="unprocessed" selected>', false);
        $this->get('/pos/phones/trade-in')->assertOk()->assertSee('<option value="unprocessed" selected>', false);
        $this->tradeIn(['rows' => [['imei' => $this->imei(50), 'type' => 'Phone', 'make' => 'Apple', 'model' => 'iPhone 12', 'purchase' => '90', 'sale' => '140', 'place' => 'unprocessed']]])->assertSessionHasNoErrors();
        $this->assertSame('unprocessed', DB::table('ra_serial_units')->value('status'));
        // An old copy of the page that doesn't know the new boxes leaves them alone.
        $this->rules([])->assertSessionHasNoErrors();
        $this->assertSame(['yes', 'United Kingdom', (int) $a->ra_customer_id], [PhoneRules::shop($this->shop)['exact'], PhoneRules::shop($this->shop)['country'], PhoneRules::shop($this->shop)['customer']]);
        $them = $this->actingAs($this->other)->post('/pos/accounts/new', ['name' => 'Their customer', 'kind' => 'customer']);
        $this->rules(['customer' => 'x · #'.DB::table('ra_customers')->where('ra_shop_id', $this->other->ra_shop_id)->value('id')])->assertSessionHasErrors('customer');
        $this->rules(['trade_place' => '', 'customer' => '', 'country' => ''])->assertSessionHasNoErrors();
        $this->assertSame(['', 0, ''], [PhoneRules::shop($this->shop)['trade_place'], PhoneRules::shop($this->shop)['customer'], PhoneRules::shop($this->shop)['country']]);
        $this->assertSame('no', PhoneRules::shop((int) $this->other->ra_shop_id)['exact']);
    }

    public function test_a_repair_needs_its_parts_first_when_the_shop_says_so(): void
    {
        $this->rules(['parts' => 'yes'])->assertSessionHasNoErrors();
        $this->postJson('/pos/phones/repairs/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'name' => 'Harbour Mobiles', 'phone' => '07700900123', 'items' => [['make' => 'Apple', 'model' => 'iPhone 12', 'imei' => $this->imei(1), 'fault' => 'Cracked screen', 'cost' => '40', 'warranty' => 30]]])->assertOk();
        $id = (int) DB::table('ra_repairs')->value('id');
        $go = fn (string $how, string $charge, int $p) => $this->postJson('/pos/phones/repairs/handover', ['request_key' => (string) Str::uuid(), 'items' => [['id' => $id, 'charge' => $charge, 'outcome' => $how]], 'receiver' => 'Sam Lee', 'method' => 'customer_collection', 'checked' => true, 'pay' => 'card', 'expect' => $p, 'expect_back' => 0]);
        $go('repaired', '40', 4000)->assertStatus(422)->assertSee('has no parts recorded');
        $go('not_repaired', '0', 0)->assertOk();
    }

    public function test_the_logo_titles_and_terms_are_on_the_shops_papers_only(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $a = $this->add('Harbour Mobiles'); $this->stock(1, 2);
        $sale = $this->sell(1, (int) $a->ra_customer_id);
        $pdf = fn (string $u) => $this->read((string) $this->actingAs($this->owner)->get($u)->assertOk()->getContent());
        $this->assertStringContainsString('Payment: On account', $pdf("/pos/accounts/sales/$sale/pdf"));
        $this->assertStringNotContainsString('[picture]', $pdf("/pos/accounts/sales/$sale/pdf"));
        $save = fn (array $d) => $this->actingAs($this->owner)->post('/pos/accounts/wording', $d);
        $logo = fn () => \Illuminate\Http\UploadedFile::fake()->image('logo.png', 900, 300);
        $save(['logo' => $logo(), 'invoice_title' => 'Tax invoice', 'order_terms' => 'Deliver before noon', 'order_to' => 'Unit 9, Test Park', 'repair_terms' => 'Collect within 90 days', 'seller_words' => 'I own this device.', 'bank_usd' => 'Dollar Test Bank', 'bank_details' => 'Pound Test Bank'])->assertSessionHasNoErrors();
        $files = \Illuminate\Support\Facades\Storage::disk('local')->allFiles('paper-logos');
        $this->assertCount(1, $files);
        $this->assertSame([640, 213], array_slice(getimagesizefromstring(\Illuminate\Support\Facades\Storage::disk('local')->get($files[0])), 0, 2));
        $out = $pdf("/pos/accounts/sales/$sale/pdf");
        foreach (['[picture]', 'Tax invoice', 'Pound Test Bank'] as $w) $this->assertStringContainsString($w, $out);
        $this->get("/pos/sales/$sale")->assertOk()->assertSee('data:image/jpeg;base64,', false)->assertSee('Harbour Mobiles');
        $this->get('/pos/accounts/wording')->assertOk()->assertSee('Take the logo off')->assertSee('Unit 9, Test Park');
        DB::table('ra_sale_extras')->where('ra_sale_id', $sale)->update(['currency' => 'USD', 'currency_minor' => 20000, 'rate_micro' => 1333333]);
        $out = $pdf("/pos/accounts/sales/$sale/pdf");
        $this->assertStringContainsString('Dollar Test Bank', $out); $this->assertStringNotContainsString('Pound Test Bank', $out);
        $this->assertStringContainsString('I own this device.', \App\Services\RaSellerIds::words($this->shop, 6));
        $this->assertStringNotContainsString('I own', \App\Services\RaSellerIds::words((int) $this->other->ra_shop_id, 6));
        $this->postJson('/pos/phones/repairs/new', ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'name' => 'Nora Sample', 'phone' => '07700900123', 'items' => [['make' => 'Apple', 'model' => 'iPhone 12', 'imei' => $this->imei(9), 'fault' => 'Cracked screen', 'cost' => '40', 'warranty' => 30]]])->assertOk();
        $this->rules(['receipt_customer' => 'no']);
        $this->get("/pos/sales/$sale")->assertOk()->assertDontSee('<strong>Customer</strong>', false);
        $this->assertStringNotContainsString('Dollar Test Bank', json_encode(DB::table('ra_audit_logs')->pluck('details')), 'bank details never go in the log');
        // Not a picture, then a second logo in place of the first, then none.
        $save(['logo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.png', 'not a picture')])->assertSessionHasErrors('logo');
        $save(['logo' => $logo()])->assertSessionHasNoErrors();
        $this->assertCount(1, $now = \Illuminate\Support\Facades\Storage::disk('local')->allFiles('paper-logos')); $this->assertNotSame($files, $now);
        $this->assertSame('Tax invoice', PhoneRules::shop($this->shop)['invoice_title'], 'boxes that were not sent stay as they are');
        $save(['no_logo' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles('paper-logos'));
        $m = $this->person('mia', 'manager', $this->shop);
        $this->actingAs($m)->post('/pos/accounts/wording', ['invoice_title' => 'Mine'])->assertForbidden();
    }

    // ---------------------------------------------------------------- returns and deliveries

    private function back(array $n, int $expect, array $d = [])
    {
        return $this->actingAs($this->owner)->post('/pos/phones/returns/new/customer', $d + ['imeis' => implode(' ', array_map(fn ($i) => $this->imei($i), $n)), 'place' => 'in_stock', 'money' => 'cash', 'category' => 'unwanted', 'reason' => 'Not needed now', 'request_key' => (string) Str::uuid(), 'expect' => $expect]);
    }

    public function test_a_return_can_be_split_kept_back_and_left_unprocessed(): void
    {
        DB::table('ra_cash_sessions')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'opened_by' => $this->owner->id, 'opening_pence' => 50000, 'status' => 'open', 'ledger_version' => 2, 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $till = fn () => (int) \App\Support\RaRetailCashLedger::summary(DB::table('ra_cash_sessions')->first())['expected_pence'];
        $a = $this->add('Harbour Mobiles'); $this->stock(1, 6); $c = (int) $a->ra_customer_id;
        foreach ([1, 2, 3, 4] as $n) $this->sell($n, $c, ['pay' => 'bank']);
        $t0 = $till();
        // Two sales, £300 due back: £20 is kept, £100 goes in cash, £50 by card and £130 by bank.
        $split = ['money' => 'split', 'keep' => '20', 'cash' => '100', 'card' => '50', 'bank' => '130', 'place' => 'unprocessed'];
        $this->back([1, 2], 30000, ['bank' => '150'] + $split)->assertSessionHasErrors('money');
        $this->assertSame([0, 0], [DB::table('ra_phone_returns')->count(), DB::table('ra_sale_refunds')->count()], 'a wrong split changes nothing');
        $go = $split + ['request_key' => (string) Str::uuid()];
        foreach ([1, 2] as $x) $this->back([1, 2], 30000, $go)->assertSessionHasNoErrors();
        $r = DB::table('ra_phone_returns')->sole();
        $this->assertSame([10000, 5000, 13000, 2000], [(int) $r->cash_pence, (int) $r->card_pence, (int) $r->bank_pence, (int) $r->kept_pence]);
        $this->assertSame(['unprocessed', 'unprocessed'], DB::table('ra_serial_units')->whereIn('serial', [$this->imei(1), $this->imei(2)])->pluck('status')->all());
        $this->assertSame(30000, (int) DB::table('ra_sale_refunds')->where('status', 'completed')->sum('amount_pence'));
        $this->assertSame(0, $this->agree($a));
        $this->assertSame(-10000, $till() - $t0, 'only the cash that was handed over left the till');
        $out = collect(Accounts::trial($this->shop))->mapWithKeys(fn ($x) => [$x[1] => $x[2]]);
        $this->assertSame([-10000, -5000, 60000 - 13000], [$out['Cash'], $out['Card payments'], $out['Bank transfers, no account chosen']]);
        $this->assertSame(-2000, $out['Credits given and received']);
        // One way only, with some kept: the till loses just what was given.
        $t1 = $till();
        $this->back([3], 15000, ['keep' => '15'])->assertSessionHasNoErrors();
        $this->assertSame([-13500, 0], [$till() - $t1, $this->agree($a)]);
        // On the account, with some kept: the customer is credited with the rest.
        $this->back([4], 15000, ['money' => 'account', 'keep' => '10'])->assertSessionHasNoErrors();
        $this->assertSame(-14000, $this->agree($a));
        // More than the money due, and a walk-in with nobody to hold it.
        $this->sell(5, $c, ['pay' => 'bank']);
        $this->back([5], 15000, ['keep' => '151'])->assertSessionHasErrors('keep');
        $this->sell(6, 0, ['pay' => 'bank']);
        $this->back([6], 15000, ['keep' => '5'])->assertSessionHasErrors('keep');
        $this->back([6], 15000, ['money' => 'bank'])->assertSessionHasNoErrors();
        $this->agree($a);
    }

    public function test_a_return_paper_is_printed_and_sent_only_by_its_shop(): void
    {
        $a = $this->add('Harbour Mobiles', 'customer', ['email' => 'buyer@example.test', 'mobile' => '07700 900222']); $this->stock(1, 2);
        $this->sell(1, (int) $a->ra_customer_id, ['pay' => 'bank']);
        $this->back([1], 15000, ['money' => 'bank', 'place' => 'qc'])->assertSessionHasNoErrors();
        $id = (int) DB::table('ra_phone_returns')->value('id'); $at = "/pos/phones/returns/$id";
        $this->get($at)->assertOk()->assertSee('Print 80mm')->assertSee('Wholesale')->assertSee('buyer@example.test');
        $pdf = $this->read($this->get("$at/pdf")->assertOk()->getContent());
        foreach (["Return $id", $this->imei(1), 'Harbour Mobiles', 'Money due back was sent by bank transfer.'] as $w) $this->assertStringContainsString($w, $pdf);
        \Illuminate\Support\Facades\Mail::purge('array');
        $box = fn () => \Illuminate\Support\Facades\Mail::mailer('array')->getSymfonyTransport()->messages();
        $mail = ['to' => 'buyer@example.test', 'words' => 'Here it is', 'request_key' => (string) Str::uuid()];
        foreach ([1, 2] as $x) $this->post("$at/email", $mail)->assertSessionHasNoErrors();
        $this->assertCount(1, $box(), 'pressing twice sends once');
        $this->assertStringContainsString("return-$id.pdf", $box()[0]->getOriginalMessage()->toString());
        $url = $this->post("$at/whatsapp", ['phone' => '07700 900222'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/447700900222?text=', $url);
        preg_match('~https?://\S+/pos/return-link/\S+~', rawurldecode($url), $m);
        auth()->logout();
        $this->get($m[0])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(str_replace("return-link/$id", 'return-link/'.($id + 1), $m[0]))->assertNotFound();
        $this->get("/pos/return-link/$id")->assertNotFound();
        $this->actingAs($this->other);
        $this->get("$at/pdf")->assertNotFound(); $this->post("$at/email", ['request_key' => (string) Str::uuid()] + $mail)->assertNotFound(); $this->post("$at/whatsapp", ['phone' => '07700900222'])->assertNotFound();
        config(['ra_phone_trade.shops' => (string) $this->other->ra_shop_id]);
        $this->get($m[0])->assertNotFound();
    }

    public function test_a_delivery_entered_by_mistake_can_be_deleted_until_something_is_sold(): void
    {
        $b = $this->stock(1, 3); $keep = $this->stock(10, 2);
        Accounts::sync($this->shop); $s = Accounts::query($this->shop)->where('s.name', 'North Supply')->first();
        $was = $this->agree($s);
        $m = $this->person('mia', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $m->id]);
        $this->rules(['may' => [$m->id => array_diff_key(array_fill_keys(array_keys(PhoneRules::TICKS), '1'), ['delete' => 1])]])->assertSessionHasNoErrors();
        $this->actingAs($m)->delete("/pos/phones/deliveries/$b->id")->assertForbidden();
        $this->get("/pos/phones/deliveries/$b->id")->assertOk()->assertDontSee('Delete this delivery');
        $this->actingAs($this->other)->delete("/pos/phones/deliveries/$b->id")->assertNotFound();
        $this->actingAs($this->owner)->get("/pos/phones/deliveries/$b->id")->assertOk()->assertSee('Delete this delivery')->assertSee('Send to a technician');
        $this->assertSame(5, (int) DB::table('ra_stocks')->sum('quantity'));
        $this->delete("/pos/phones/deliveries/$b->id")->assertRedirect('/pos/phones/deliveries')->assertSessionHasNoErrors();
        $this->assertSame([2, 3, 1], [(int) DB::table('ra_stocks')->sum('quantity'), DB::table('ra_serial_units')->where('status', 'removed')->count(), DB::table('ra_phone_batches')->count()]);
        $this->assertSame((int) $b->cost_pence, $this->agree($s) - $was, 'the supplier is owed that much less');
        $this->delete("/pos/phones/deliveries/$b->id")->assertNotFound();
        // The same phones can come in again on the right delivery.
        $again = $this->stock(1, 3);
        $this->assertSame([5, $was], [(int) DB::table('ra_stocks')->sum('quantity'), $this->agree($s)]);
        $this->sell(2, 0, ['pay' => 'bank']);
        $this->delete("/pos/phones/deliveries/$again->id")->assertSessionHasErrors('delivery');
        $this->assertSame([4, 2], [(int) DB::table('ra_stocks')->sum('quantity'), DB::table('ra_phone_batches')->count()]);
        $this->tradeIn()->assertSessionHasNoErrors();
        $this->delete('/pos/phones/deliveries/'.DB::table('ra_phone_batches')->max('id'))->assertSessionHasErrors('delivery');
    }

    // ---------------------------------------------------------------- reports

    public function test_the_trial_balance_takes_dates_and_profit_goes_by_week_month_and_year(): void
    {
        $a = $this->add('Harbour Mobiles'); $this->stock(1, 4); $c = (int) $a->ra_customer_id;
        $this->sell(1, $c); $this->sell(2, $c, ['pay' => 'bank']);
        $this->pay($a, '100')->assertSessionHasNoErrors(); // settles part of a sale
        $this->pay($a, '80')->assertSessionHasNoErrors(); // £50 settles the rest and £30 is in advance
        $this->assertSame(-3000, $this->agree($a));
        $today = now('Europe/London')->toDateString();
        $rows = collect($this->get("/pos/accounts/trial-balance?from=$today&to=$today")->assertOk()->assertSee('All dates')->viewData('rows'));
        $this->assertSame(0, $rows->sum(2));
        $this->assertSame([33000, -3000], [$rows->firstWhere(1, 'Bank transfers, no account chosen')[2], $rows->firstWhere(1, 'Harbour Mobiles')[2]]);
        $this->assertNull($rows->firstWhere(1, 'Phones bought'), 'the delivery came in earlier');
        $this->assertSame([], $this->get('/pos/accounts/trial-balance?from=2020-01-01&to=2020-02-01')->assertOk()->viewData('rows'));
        $this->get("/pos/accounts/trial-balance?from=$today&format=xlsx")->assertOk();
        foreach (['week' => 12, 'month' => 12, 'year' => 5] as $by => $n) {
            $rows = $this->get("/pos/accounts/profit?by=$by")->assertOk()->viewData('rows');
            $last = end($rows);
            $this->assertSame([$n, 30000, 10000], [count($rows), $last[1], $last[6]], $by);
            $this->assertSame(0, $rows[$n - 2][1]);
        }
        $this->get('/pos/accounts/profit?by=month&format=xlsx')->assertOk();
        // A phone that came back and waits in QC is still the shop's, so only its sale is undone.
        $this->back([2], 15000, ['money' => 'bank', 'place' => 'qc'])->assertSessionHasNoErrors();
        $rows = $this->get('/pos/accounts/profit?by=month')->viewData('rows'); $last = end($rows);
        $this->assertSame([15000, -10000, 5000], [$last[1], $last[2], $last[6]]);
        $this->actingAs($this->person('mia', 'manager', $this->shop))->get('/pos/accounts/profit')->assertForbidden();
    }

    public function test_lists_sort_by_a_heading_and_stock_groups_by_vat_or_supplier(): void
    {
        $this->add('Bravo', 'customer', []); $this->add('Alpha'); $this->add('charlie');
        $names = fn (string $q) => collect($this->actingAs($this->owner)->get('/pos/accounts?'.$q)->assertOk()->viewData('list')->items())->pluck('name')->all();
        $this->assertSame(['Alpha', 'Bravo', 'charlie'], $names('s=name'));
        $this->assertSame(['charlie', 'Bravo', 'Alpha'], $names('s=-name'));
        $names('s=nonsense');
        $b = $this->stock(1, 2); $this->stock(3, 1, 'South Supply');
        $this->get('/pos/phones/list?by[]=supplier&by[]=model')->assertOk()->assertSee('South Supply')->assertSee('North Supply');
        $this->get('/pos/phones/list?by[]=tax')->assertOk()->assertSee('VAT type');
        $this->assertStringNotContainsString('South Supply', $this->sheet('/pos/phones/list?by[]=supplier&by[]=model&format=buyers'));
        $this->assertStringContainsString('South Supply', $this->sheet('/pos/phones/list?by[]=supplier&by[]=model&format=full'));
        $csv = $this->post('/pos/phones/labels', ['as' => 'csv', 'price' => 1, 'copies' => 1, 'layout' => 'roll_50x25', 'units' => DB::table('ra_serial_units')->whereIn('serial', [$this->imei(1), $this->imei(2)])->pluck('id')->implode(',')]);
        $csv->assertOk(); $text = $csv->streamedContent() ?: $csv->getContent();
        $this->assertStringContainsString($this->imei(2), $text); $this->assertStringNotContainsString($this->imei(3), $text);
    }

    public function test_other_shops_see_none_of_it_and_the_change_can_be_taken_back(): void
    {
        config(['ra_phone_trade.shops' => (string) $this->shop]);
        $this->actingAs($this->other);
        foreach (['/pos/accounts/dashboard', '/pos/phones/trade-ins', '/pos/phones/end-of-day', '/pos/phones/trade-ins/new/'.Str::uuid().'/seller/state'] as $u) $this->get($u)->assertNotFound();
        $this->post('/pos/phones/end-of-day/count')->assertNotFound();
        $m = require database_path('migrations/2026_12_31_150000_add_rest_of_phone_trader_screens.php');
        $m->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('ra_day_counts'));
        // The screens still work on the database as it was.
        $this->actingAs($this->owner);
        foreach (['/pos/accounts', '/pos/accounts/new', '/pos/phones/trade-in', '/pos/phones/add', '/pos/phones/deliveries', '/pos/phones/end-of-day', '/pos/phones/sale'] as $u) $this->get($u)->assertOk();
        $this->tradeIn()->assertSessionHasNoErrors();
        $this->add('Plain address', 'customer', ['address' => '1 Old Road']);
        $m->up();
        $this->assertSame(1, (int) DB::table('ra_phone_batches')->value('trade_in'), 'earlier trade-ins join the list');
        $this->get('/pos/phones/trade-ins')->assertOk()->assertSee('Nora Sample');
    }
}
