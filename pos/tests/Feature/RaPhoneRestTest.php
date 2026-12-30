<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneMenu, PhoneMoves, PhoneNames, PhoneRules, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Schema};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The page by page review: ledger, payment receipts, sending after a sale, returns, one-sale wording, quick add, accessories, favourites, renaming and guides. Made-up people and numbers. */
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

    private function off(User $m, array $ticks): void
    {
        DB::table('ra_phone_people')->updateOrInsert(['user_id' => $m->id], ['ra_shop_id' => $this->shop, 'off' => json_encode($ticks), 'updated_by' => $this->owner->id, 'updated_at' => now()]);
    }

    private function rules(array $some): void
    {
        PhoneRules::put($this->shop, (int) $this->owner->id, $some);
    }

    public function test_the_ledger_page_opens_a_statement_between_dates(): void
    {
        $a = $this->add('Harbour Phones');
        $this->get('/pos/accounts/ledger')->assertOk()->assertSee('Harbour Phones')->assertSee('· #'.$a->id, false);
        $this->get('/pos/accounts/ledger?account='.urlencode('Harbour Phones · #'.$a->id).'&from=2026-12-01&to=2026-12-31')->assertRedirect(route('ra.accounts.show', ['id' => $a->id, 'from' => '2026-12-01', 'to' => '2026-12-31']));
        $this->get('/pos/accounts/ledger?account=Nobody')->assertSessionHasErrors('account');
        $this->actingAs($this->other)->get('/pos/accounts/ledger?account='.urlencode('x · #'.$a->id))->assertSessionHasErrors('account');
        $m = $this->manager('m1');
        $this->off($m, ['accounts']);
        $this->actingAs($m)->get('/pos/accounts/ledger')->assertForbidden();
    }

    public function test_a_payment_has_a_receipt_to_print_and_send(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $a = $this->add('Harbour Phones');
        $this->stock(1, 1);
        $sale = $this->sell(1, (int) $a->ra_customer_id);
        $this->post("/pos/accounts/$a->id/money", ['direction' => 'in', 'amount' => '200', 'method' => 'cash', 'paid_on' => now()->format('Y-m-d'), 'note' => 'Thanks', 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id])->assertRedirect()->assertSessionHas('receipt');
        $id = (int) DB::table('ra_account_money')->max('id');
        $this->get("/pos/accounts/$a->id")->assertSee('Receipt for this payment')->assertSee("/pos/accounts/money/$id");
        $this->get("/pos/accounts/money/$id")->assertOk()->assertSeeInOrder(['Payment receipt '.$id, 'Harbour Phones', '£200.00', "For sale #$sale", '£150.00', 'Paid in advance', '£50.00', 'Balance after, we owe', '£50.00', 'Thanks']);
        $pdf = $this->read($this->get("/pos/accounts/money/$id/pdf")->assertOk()->assertHeader('content-type', 'application/pdf')->getContent());
        $this->assertStringContainsString('Received from Harbour Phones', $pdf);
        $this->assertStringContainsString('£200.00', $pdf);
        $go = $this->post("/pos/accounts/money/$id/whatsapp", ['phone' => '07700 900123'])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/447700900123?text=', $go);
        preg_match('#https?://[^\s]+/pos/money-link/\S+#', urldecode($go), $l);
        auth()->logout();
        $this->get($l[0])->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/pos/money-link/$id")->assertNotFound();
        $this->actingAs($this->other)->get("/pos/accounts/money/$id")->assertNotFound();
        $m = $this->manager('m2'); $this->off($m, ['accounts']);
        $this->actingAs($m)->get("/pos/accounts/money/$id")->assertForbidden();
    }

    public function test_an_invoice_can_be_sent_right_after_the_sale(): void
    {
        $a = $this->add('Harbour Phones', 'customer', ['email' => 'buyer@example.test', 'phone' => '07700900123']);
        $this->stock(1, 2);
        $sale = $this->sell(1, (int) $a->ra_customer_id);
        $this->get("/pos/sales/$sale")->assertOk()->assertSee('sl-after', false)->assertSee('data-e="buyer@example.test"', false)->assertSee(route('ra.accounts.pdf', $sale))->assertSee(route('ra.accounts.excel', $sale));
        $this->rules(['after' => 'clear']);
        $this->postJson('/pos/phones/sale', ['pay' => 'account', 'token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $a->ra_customer_id, 'lines' => [['s' => $this->imei(2), 'p' => '150']], 'expect' => 15000])->assertOk();
        $this->get('/pos/phones/sale')->assertOk()->assertSee('Invoice #'.($sale + 1).', Harbour Phones')->assertSee('?print=1', false);
        $this->get('/pos/phones/sale')->assertOk()->assertDontSee('sl-after');
        config(['ra_phone_trade.shops' => (string) $this->other->ra_shop_id]);
        $this->get("/pos/sales/$sale")->assertOk()->assertDontSee('sl-after');
    }

    public function test_moves_carry_a_note_for_each_phone_and_count_by_technician(): void
    {
        $this->actingAs($this->owner);
        $this->stock(1, 3);
        $tech = $this->person('smith', 'staff', $this->shop);
        $tech->forceFill(['name' => 'J. Smith'])->save();
        [$a, $b, $c] = [$this->imei(1), $this->imei(2), $this->imei(3)];
        $this->get('/pos/phones/move')->assertOk()->assertSee('Not repaired');
        $this->post('/pos/phones/move', ['imeis' => "$a\n$b\n$c", 'to' => 'technician', 'technician_id' => $tech->id, 'note' => 'Job 7'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/move', ['imeis' => "$a\n$b", 'to' => 'in_stock', 'result' => 'Repaired', 'note' => 'Back', 'notes' => [$a => 'New screen']])->assertSessionHasNoErrors();
        $this->post('/pos/phones/move', ['imeis' => $c, 'to' => 'in_stock', 'result' => 'Not repaired'])->assertSessionHasNoErrors();
        $this->post('/pos/phones/move', ['imeis' => $c, 'to' => 'qc', 'result' => 'Exploded'])->assertSessionHasErrors('result');
        $this->assertDatabaseHas('ra_unit_events', ['ra_shop_id' => $this->shop, 'note' => 'Repaired. Back. New screen']);
        $this->assertDatabaseHas('ra_unit_events', ['ra_shop_id' => $this->shop, 'note' => 'Repaired. Back']);
        $n = PhoneMoves::technicians($this->shop, [(int) $this->branch->id], []);
        $this->assertSame([['J. Smith', 3, 3, 2, 1]], array_map(fn ($x) => [$x['name'], $x['given'], $x['back'], $x['Repaired'], $x['Not repaired']], $n));
        $this->get('/pos/phones/moves?view=tech')->assertOk()->assertSee('J. Smith');
        $this->get('/pos/phones/moves?view=place')->assertOk()->assertSee('With a technician');
        $this->assertSame([], PhoneMoves::technicians((int) $this->other->ra_shop_id, [(int) $this->branch->id], []));
    }

    public function test_reports_for_the_receipt_printer_models_in_a_delivery_and_sales_beside_minimum_stock(): void
    {
        $a = $this->add('Harbour Phones');
        $b = $this->stock(1, 3);
        $this->sell(1, (int) $a->ra_customer_id);
        $day = now('Europe/London')->format('Y-m-d');
        $this->get("/pos/phones/activity?form=sales&from=$day&to=$day&format=slip")->assertOk()->assertSee('80mm')->assertSee('£150.00');
        $this->get("/pos/phones/activity?form=sales&from=$day&to=$day")->assertOk()->assertSee('Print 80mm');
        $this->get("/pos/phones/deliveries/$b->id")->assertOk()->assertSeeInOrder(['Each model', 'iPhone 13', '£100.00', '£300.00']);
        $this->get('/pos/phones/levels')->assertOk()->assertSee('Sold in 30 days')->assertSee('Returned in 30 days');
        $this->get('/pos/phones/repairs/report/people')->assertOk()->assertSee('Technicians');
        $this->get('/pos/accounts/new')->assertSeeInOrder(['Type', 'Usual currency', 'Name']);
        $words = json_encode(PhoneMenu::groups($this->owner));
        foreach (['Ledger', 'Moves by technician', 'Technicians'] as $w) $this->assertStringContainsString($w, $words);
    }

    /** An accessory with a cost and some in stock at the branch. */
    private function thing(string $name, int $have = 20, int $cost = 200, int $price = 500): int
    {
        $id = (int) DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'name' => $name, 'sku' => 'AC-'.Str::slug($name), 'category' => 'Cases', 'price_pence' => $price, 'cost_pence' => $cost, 'vat_bps' => 0, 'serialized' => 0, 'is_active' => 1, 'publish_website' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'ra_product_id' => $id, 'quantity' => $have, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function have(int $id): int
    {
        return (int) DB::table('ra_stocks')->where('ra_product_id', $id)->where('ra_branch_id', $this->branch->id)->value('quantity');
    }

    /** Two phones at £150 and four cases at £5, on the customer's account unless said. */
    private function mixed(object $a, int $case, string $pay = 'account'): int
    {
        $this->actingAs($this->owner)->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $a->ra_customer_id, 'pay' => $pay, 'lines' => [['s' => $this->imei(1), 'p' => '150'], ['s' => $this->imei(2), 'p' => '150'], ['i' => $case, 'q' => 4, 'p' => '5']], 'expect' => 32000])->assertOk();
        return (int) DB::table('ra_sales')->max('id');
    }

    private function back(array $d, string $kind = 'customer')
    {
        return $this->from('/pos/phones/returns/new/'.$kind)->post('/pos/phones/returns/new/'.$kind, $d + ['request_key' => (string) Str::uuid()] + ($kind === 'customer' ? ['place' => 'in_stock', 'money' => 'account', 'category' => 'other', 'expect' => 0] : ['returned_on' => now('Europe/London')->format('Y-m-d'), 'expect' => 0]));
    }

    public function test_a_customer_return_with_accessories_a_price_for_each_and_no_reason(): void
    {
        $a = $this->add('Harbour Phones');
        $this->stock(1, 2); $case = $this->thing('Clear case');
        $sale = $this->mixed($a, $case);
        $line = (int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->where('ra_product_id', $case)->value('id');
        $this->assertSame(16, $this->have($case));
        $this->get('/pos/phones/returns/new/customer')->assertOk()->assertSee('This is a swap');
        $this->post('/pos/phones/returns/new/customer/check', ['imeis' => $this->imei(1), 'place' => 'in_stock', 'money' => 'account', 'category' => 'other'])->assertOk()->assertSee('Accessories on these sales')->assertSee('Clear case')->assertSee('item_q['.$line.']', false)->assertSee('given['.$this->imei(1).']', false);
        // More than they paid, or more than went out, is refused and nothing changes.
        $this->back(['imeis' => $this->imei(1), 'expect' => 15000, 'given' => [$this->imei(1) => '151']])->assertSessionHasErrors('given');
        $this->back(['imeis' => $this->imei(1), 'expect' => 15000, 'item_q' => [$line => 5]])->assertSessionHasErrors('items');
        $this->assertDatabaseCount('ra_phone_returns', 0);
        $this->back(['imeis' => $this->imei(1), 'expect' => 15000, 'given' => [$this->imei(1) => '140'], 'item_q' => [$line => 3], 'item_e' => [$line => '4'], 'reason' => ''])->assertSessionHasNoErrors()->assertRedirect();
        $t = DB::table('ra_phone_returns')->first();
        $this->assertSame([null, 1, 3, 16500, 1300], [$t->reason, (int) $t->unit_count, (int) $t->other_count, (int) $t->pence, (int) $t->kept_pence]);
        $this->assertSame(19, $this->have($case));
        $this->assertDatabaseHas('ra_phone_return_units', ['ra_phone_return_id' => $t->id, 'pence' => 15000, 'given_pence' => 14000]);
        $this->assertDatabaseHas('ra_phone_return_items', ['ra_phone_return_id' => $t->id, 'quantity' => 3, 'pence' => 1500, 'given_pence' => 1200]);
        // £320 owed, £152 given back.
        $this->assertSame(16800, Accounts::balance($this->shop, $a));
        $this->get("/pos/phones/returns/$t->id")->assertOk()->assertSee('Clear case x 3')->assertSee('Given back £140.00')->assertSee('1 phone, 3 accessories')->assertSee('Kept back: £13.00');
        $this->assertStringContainsString('Clear case x 3', $this->read($this->get("/pos/phones/returns/$t->id/pdf")->getContent()));
        $this->get('/pos/phones/returns')->assertOk()->assertSee('Accessories');
        // The last case alone, broken, found by its sale number.
        $this->post('/pos/phones/returns/new/customer/check', ['sale_no' => (string) $sale, 'place' => 'in_stock', 'money' => 'account', 'category' => 'faulty'])->assertOk()->assertSee('Return accessories');
        $this->back(['item_q' => [$line => 1], 'item_place' => 'damaged'])->assertSessionHasNoErrors();
        $this->assertSame(19, $this->have($case));
        $this->assertDatabaseHas('ra_phone_return_items', ['quantity' => 1, 'pence' => 500, 'place' => 'damaged']);
        $this->back(['item_q' => [$line => 1]])->assertSessionHasErrors('items');
        $this->assertSame(16300, Accounts::balance($this->shop, $a));
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)), 'the trial balance balances');
    }

    public function test_a_return_dated_earlier_in_dollars_and_a_swap(): void
    {
        $a = $this->add('Harbour Phones');
        $this->stock(1, 3); $case = $this->thing('Clear case');
        $sale = $this->mixed($a, $case, 'bank');
        DB::table('ra_sales')->where('id', $sale)->update(['created_at' => now()->subDays(5)]);
        $day = fn (int $n) => now('Europe/London')->subDays($n)->format('Y-m-d');
        $this->back(['imeis' => $this->imei(1), 'expect' => 15000, 'returned_on' => $day(9)])->assertSessionHasErrors('on');
        $this->back(['imeis' => $this->imei(1), 'expect' => 15000, 'returned_on' => $day(2), 'money' => 'bank', 'currency' => 'USD', 'rate' => '1.25', 'given' => [$this->imei(1) => '175']])->assertSessionHasNoErrors();
        $t = DB::table('ra_phone_returns')->first();
        $this->assertSame([$day(2), 'USD', 17500, 1000], [substr($t->returned_on, 0, 10), $t->currency, (int) $t->currency_minor, (int) $t->kept_pence]);
        $this->get("/pos/phones/returns/$t->id")->assertSee('Agreed as US$175.00 at 1.25 to £1');
        // Money and VAT stay on today.
        $this->assertSame($day(0), substr((string) DB::table('ra_sale_refunds')->value('completed_at'), 0, 10));
        // A manager without the tick can't date it earlier.
        $m = $this->manager('m3'); $this->off($m, ['correct']);
        $this->actingAs($m)->back(['imeis' => $this->imei(2), 'expect' => 15000, 'returned_on' => $day(1)])->assertSessionHasErrors('on');
        // A swap keeps the money for the next sale, whatever was chosen, and goes there.
        $this->actingAs($this->owner)->back(['imeis' => $this->imei(2), 'expect' => 15000, 'swap' => 1, 'money' => 'cash'])->assertSessionHasNoErrors()->assertRedirect(route('ra.phones.sale', ['customer' => $a->ra_customer_id]));
        $this->getJson('/pos/phones/sale/owed?customer_id='.$a->ra_customer_id)->assertJson(['owed' => 15000]);
        // Not for somebody without a name.
        $walk = $this->sell(3, 0, ['pay' => 'cash']);
        $this->back(['imeis' => $this->imei(3), 'expect' => 15000, 'swap' => 1])->assertSessionHasErrors();
        $this->actingAs($this->other)->back(['sale_no' => (string) $walk, 'item_q' => [(int) DB::table('ra_sale_lines')->where('ra_sale_id', $sale)->where('ra_product_id', $case)->value('id') => 1]])->assertSessionHasErrors('items');
        $this->get('/pos/phones/returns/new/customer/check')->assertRedirect('/pos/phones/returns/new/customer');
    }

    public function test_a_supplier_return_with_a_credit_for_each_phone_and_accessories(): void
    {
        $b = $this->stock(1, 3); $case = $this->thing('Clear case');
        $s = (int) $b->ra_po_supplier_id;
        $this->actingAs($this->owner)->get('/pos/phones/returns/new/supplier')->assertOk()->assertSee('Credit each')->assertSee('Clear case · #'.$case, false);
        $items = [['n' => 'Clear case · #'.$case, 'q' => 5, 'p' => ''], ['n' => '', 'q' => 1]];
        $this->post('/pos/phones/returns/new/supplier/check', ['supplier_id' => $s, 'returned_on' => now()->format('Y-m-d'), 'imeis' => $this->imei(1).' '.$this->imei(2), 'items' => $items])->assertOk()->assertSee('credit['.$this->imei(1).']', false)->assertSee('£10.00');
        $this->back(['supplier_id' => $s, 'imeis' => $this->imei(1), 'expect' => 10000, 'items' => [['n' => 'Clear case · #'.$case, 'q' => 21]]], 'supplier')->assertSessionHasErrors('items');
        $this->back(['supplier_id' => $s, 'imeis' => $this->imei(1), 'expect' => 10000, 'items' => [['n' => 'Something new', 'q' => 1]]], 'supplier')->assertSessionHasErrors('items');
        $this->assertDatabaseCount('ra_phone_returns', 0);
        $this->back(['supplier_id' => $s, 'imeis' => $this->imei(1).' '.$this->imei(2), 'expect' => 20000, 'credit' => [$this->imei(1) => '80'], 'items' => $items, 'less' => '5'], 'supplier')->assertSessionHasNoErrors();
        $t = DB::table('ra_phone_returns')->first();
        $this->assertSame([18500, 2, 5], [(int) $t->pence, (int) $t->unit_count, (int) $t->other_count]);
        $this->assertSame(15, $this->have($case));
        $this->get("/pos/phones/returns/$t->id")->assertOk()->assertSee('Clear case x 5')->assertSee('2 phones, 5 accessories');
        $this->back(['supplier_id' => $s, 'items' => [['n' => 'Clear case · #'.$case, 'q' => 1, 'p' => '1.50']], 'way' => 'cash'], 'supplier')->assertSessionHasNoErrors();
        $this->assertSame(14, $this->have($case));
        $this->assertDatabaseHas('ra_account_money', ['pence' => 150, 'method' => 'cash', 'direction' => 'in']);
    }

    public function test_bank_details_and_terms_for_one_sale_only(): void
    {
        $a = $this->add('Harbour Phones');
        $this->stock(1, 2);
        DB::table('ra_trade_settings')->updateOrInsert(['ra_shop_id' => $this->shop], ['bank_details' => 'Usual Bank 11-22-33', 'invoice_terms' => 'Usual terms', 'show_balance' => 1, 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/phones/sale')->assertOk()->assertSee('for this sale only')->assertSee('Usual Bank 11-22-33');
        $one = $this->sell(1, (int) $a->ra_customer_id, ['pay' => 'account', 'own' => ['bank', 'terms'], 'own_bank' => 'Other Bank 44-55-66', 'own_terms' => '']);
        $two = $this->sell(2, (int) $a->ra_customer_id);
        $first = $this->read($this->get("/pos/accounts/sales/$one/pdf")->getContent()); $second = $this->read($this->get("/pos/accounts/sales/$two/pdf")->getContent());
        $this->assertStringContainsString('Other Bank 44-55-66', $first);
        $this->assertStringNotContainsString('Usual', $first);
        $this->assertStringContainsString('Usual Bank 11-22-33', $second);
        $this->assertStringContainsString('Usual terms', $second);
        $this->get("/pos/sales/$one")->assertOk()->assertSee('Other Bank 44-55-66');
        $this->assertStringNotContainsString('44-55-66', (string) DB::table('ra_audit_logs')->pluck('details')->implode(' '));
        // Kept with a draft as well.
        $this->stock(3, 1);
        $id = $this->postJson('/pos/phones/draft', ['branch_id' => $this->branch->id, 'lines' => [['s' => $this->imei(3), 'q' => 1, 'p' => '150']], 'own' => ['bank'], 'own_bank' => 'Draft Bank'])->assertOk()->json('id');
        $this->get('/pos/phones/sale?draft='.$id)->assertOk()->assertSee('Draft Bank');
    }
}
