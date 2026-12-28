<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, Invoices, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Accounts, balances, statements, trial balance and invoices for phone traders. Made-up people and numbers. */
class RaPhoneAccountsTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "accounts-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "accounts-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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
        $url = $this->actingAs($this->owner)->postJson('/pos/phones/sale', $d + ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $customer, 'lines' => [['s' => $this->imei($n), 'p' => '150']], 'expect' => 15000])->assertOk()->json('url');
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

    public function test_closed_when_off_and_to_other_roles_and_shops(): void
    {
        $a = $this->add('Buyer Ltd');
        $this->stock(1, 1); $sale = $this->sell(1, (int) $a->ra_customer_id);
        foreach (['', '/new', '/import', '/trial-balance', '/wording', '/sales', "/$a->id", "/sales/$sale/pdf", "/sales/$sale/excel"] as $p) {
            $this->actingAs($this->owner)->get('/pos/accounts'.$p)->assertOk();
            $this->actingAs($this->person('c'.md5($p), 'cashier', $this->shop))->get('/pos/accounts'.$p)->assertForbidden();
        }
        foreach (["/$a->id", "/sales/$sale/pdf", "/sales/$sale/excel"] as $p) $this->actingAs($this->other)->get('/pos/accounts'.$p)->assertNotFound();
        $this->actingAs($this->other)->get('/pos/accounts')->assertOk()->assertDontSee('Buyer Ltd');
        $this->actingAs($this->other)->get('/pos/accounts/sales')->assertOk()->assertDontSee('Buyer Ltd');
        foreach (["/$a->id" => ['name' => 'x'], "/$a->id/entry" => ['kind' => 'credit', 'amount' => '1', 'entry_on' => '2026-12-01', 'request_key' => (string) Str::uuid()], "/$a->id/merge" => ['into' => 99999, 'sure' => 1], "/sales/$sale/whatsapp" => ['phone' => '07000000000', 'request_key' => (string) Str::uuid()]] as $p => $d) $this->actingAs($this->other)->post('/pos/accounts'.$p, $d)->assertNotFound();
        $mine = DB::table('ra_branches')->where('ra_shop_id', $this->other->ra_shop_id)->value('id');
        $this->actingAs($this->other)->post("/pos/accounts/$a->id/money", ['direction' => 'in', 'amount' => '1', 'method' => 'card', 'paid_on' => now()->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $mine])->assertNotFound();
        $boss = $this->person('boss', 'manager', $this->shop);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $boss->id]);
        foreach (['/trial-balance', '/import'] as $p) $this->actingAs($boss)->get('/pos/accounts'.$p)->assertForbidden();
        $this->actingAs($boss)->get("/pos/accounts/$a->id")->assertOk()->assertDontSee('Opening balance');
        $this->actingAs($boss)->post("/pos/accounts/$a->id/entry", ['kind' => 'opening', 'amount' => '5', 'entry_on' => '2026-12-01', 'request_key' => (string) Str::uuid()])->assertForbidden();
        $this->actingAs($boss)->post('/pos/accounts/wording', ['bank_details' => 'Mine'])->assertForbidden();
        $link = Invoices::link($sale);
        config(['ra_phone_trade.shops' => '0']);
        $this->actingAs($this->owner)->get('/pos/accounts')->assertNotFound();
        $this->get($link)->assertNotFound();
    }

    public function test_customer_pays_on_account_and_in_advance(): void
    {
        $this->stock(1, 4);
        $bank = $this->add('Business bank', 'bank');
        $a = $this->add('Buyer Ltd', 'customer', ['vat_number' => 'gb 123 456 789', 'company_number' => '12345678', 'email' => 'buyer@example.test']);
        $this->assertSame('GB123456789', $a->vat_number);
        $c = (int) $a->ra_customer_id;
        $one = $this->sell(1, $c); $two = $this->sell(2, $c);
        $this->assertSame(30000, $this->bal($a));
        $x = DB::table('ra_sale_extras')->where('ra_sale_id', $two)->first();
        $this->assertSame([15000, 30000], [(int) $x->balance_before_pence, (int) $x->balance_after_pence]);
        // £200 pays the first and part of the second; the same form twice counts once.
        $form = ['bank_account_id' => $bank->id, 'request_key' => (string) Str::uuid()];
        $this->pay($a, '200', 'in', $form)->assertSessionHasNoErrors();
        $this->pay($a, '200', 'in', $form)->assertSessionHasNoErrors();
        $this->pay($a, '210', 'in', $form)->assertSessionHasErrors('amount');
        $this->assertSame(10000, $this->bal($a));
        $this->assertSame(20000, $this->bal($bank));
        $this->assertSame([15000, 5000], DB::table('ra_retail_payment_events')->where('event_kind', 'collection')->orderBy('id')->pluck('applied_pence')->map(fn ($v) => (int) $v)->all());
        // £250 clears the rest and leaves £150 in advance, which the next sale can use.
        $this->pay($a, '250', 'in', ['method' => 'card'])->assertSessionHasNoErrors();
        $this->assertSame(-15000, $this->bal($a));
        $three = $this->sell(3, $c);
        $this->assertSame(0, $this->bal($a));
        $this->get("/pos/accounts/$a->id")->assertOk()->assertSee('Use it on open sales')->assertSee('Nothing owed')->assertSee('GB123456789');
        $this->post("/pos/accounts/$a->id/use")->assertSessionHasNoErrors();
        $this->assertSame(0, $this->bal($a));
        $this->assertSame(0, (int) DB::table('ra_account_money')->sum('left_pence'));
        $m = DB::table('ra_account_money')->orderBy('id')->first();
        $this->delete("/pos/accounts/money/$m->id")->assertSessionHasErrors('money');
        $this->get('/pos/accounts?show=owe_us')->assertOk()->assertDontSee('Buyer Ltd');
        $this->get("/pos/accounts/$a->id?from=".now()->addDay()->toDateString())->assertOk()->assertSee('Balance before');
        $this->get("/pos/accounts/$a->id?format=xlsx")->assertOk();
        $this->get('/pos/accounts?format=csv')->assertOk();
    }

    public function test_cash_in_advance_is_in_the_till_once(): void
    {
        $this->stock(1, 1);
        $a = $this->add('Cash buyer');
        $session = DB::table('ra_cash_sessions')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'opened_by' => $this->owner->id, 'opened_at' => now()->subHour(), 'opening_pence' => 1000, 'status' => 'open', 'ledger_version' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $till = fn () => \App\Support\RaRetailCashLedger::summary(DB::table('ra_cash_sessions')->find($session))['expected_pence'];
        $this->pay($a, '180', 'in', ['method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(19000, $till());
        $this->sell(1, (int) $a->ra_customer_id);
        $this->post("/pos/accounts/$a->id/use")->assertSessionHasNoErrors();
        $this->assertSame(19000, $till());
        $this->assertSame(-3000, $this->bal($a));
        $s = Accounts::query($this->shop)->where('s.name', 'North Supply')->first();
        $this->pay($s, '20', 'out', ['method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(17000, $till());
        $this->delete('/pos/accounts/money/'.DB::table('ra_account_money')->max('id'))->assertSessionHasNoErrors();
        $this->assertSame(19000, $till());
        $this->assertSame(-10000, $this->bal($s));
        $this->assertCount(0, \App\Services\Reports\RaExpenses::cashOuts($this->shop, [$this->branch->id]));
    }

    public function test_supplier_owed_openings_journals_and_merge(): void
    {
        $b = $this->stock(1, 3);
        $bank = $this->add('Bank A', 'bank'); $bank2 = $this->add('Bank B', 'bank');
        $s = Accounts::query($this->shop)->where('s.name', 'North Supply')->first();
        $this->assertSame(-30000, $this->bal($s));
        // Correcting a phone's purchase price corrects what the supplier is owed.
        $this->actingAs($this->owner)->postJson('/pos/phones/unit/'.DB::table('ra_serial_units')->value('id'), ['what' => 'purchase', 'value' => '90'])->assertOk();
        $this->assertSame(-29000, $this->bal($s));
        $entry = fn ($a, $d) => $this->post("/pos/accounts/$a->id/entry", $d + ['entry_on' => '2026-12-01', 'request_key' => (string) Str::uuid()]);
        $entry($s, ['kind' => 'opening', 'way' => 'we_owe', 'amount' => '50'])->assertSessionHasNoErrors();
        $entry($s, ['kind' => 'opening', 'way' => 'we_owe', 'amount' => '50'])->assertSessionHasErrors('amount');
        $entry($s, ['kind' => 'bill', 'amount' => '25', 'reference' => 'B77'])->assertSessionHasNoErrors();
        $entry($s, ['kind' => 'credit', 'way' => 'owe_us', 'amount' => '5'])->assertSessionHasNoErrors();
        $this->assertSame(-36000, $this->bal($s));
        $this->pay($s, '100', 'out', ['bank_account_id' => $bank->id])->assertSessionHasNoErrors();
        $this->pay($s, '100', 'out', ['bank_account_id' => $s->id])->assertSessionHasErrors('bank_account_id');
        $this->assertSame(-26000, $this->bal($s)); $this->assertSame(-10000, $this->bal($bank));
        $entry($bank, ['kind' => 'journal', 'way' => 'owe_us', 'amount' => '40', 'other_id' => $bank2->id])->assertSessionHasNoErrors();
        $this->assertSame(-6000, $this->bal($bank)); $this->assertSame(-4000, $this->bal($bank2));
        $this->delete('/pos/accounts/entry/'.DB::table('ra_account_entries')->where('account_id', $bank2->id)->value('id'))->assertSessionHasNoErrors();
        $this->assertSame(-10000, $this->bal($bank)); $this->assertSame(0, $this->bal($bank2));
        // The same business buys and sells: one balance.
        $c = $this->add('North Supply Sales');
        $this->sell(1, (int) $c->ra_customer_id);
        $this->post("/pos/accounts/$c->id/merge", ['into' => $s->id])->assertSessionHasErrors('sure');
        $this->post("/pos/accounts/$c->id/merge", ['into' => $bank->id, 'sure' => 1])->assertSessionHasErrors('into');
        $this->post("/pos/accounts/$c->id/merge", ['into' => $s->id, 'sure' => 1])->assertSessionHasNoErrors();
        $this->assertSame(-11000, $this->bal($s));
        $this->get("/pos/accounts/$s->id")->assertSee('Customer and supplier')->assertSee('B77');
        $this->get("/pos/accounts/$c->id")->assertNotFound();
        $this->get('/pos/accounts?show=we_owe')->assertOk()->assertSee('£110.00');
        $this->get('/pos/accounts/trial-balance')->assertOk()->assertSee('Phones bought')->assertSee('Opening balances');
        $this->get('/pos/accounts/trial-balance?format=xlsx')->assertOk();
        // Two customers can't be folded into one here.
        $x = $this->add('Second buyer');
        $this->post("/pos/accounts/$x->id/merge", ['into' => $s->id, 'sure' => 1])->assertSessionHasErrors('into');
    }

    public function test_accounts_from_excel(): void
    {
        $this->add('Already Here');
        $csv = "Company,Type,VAT No,Balance,Email\nNew Buyer,Customer,GB123456789,\"£1,200.50\",\nNew Supply,Supplier,,-300,\nBoth Ltd,Both,,(10),\nalready here,Customer,,5,\nOdd,Alien,,5,\nBad Sum,Customer,,lots,\nBad Mail,Customer,,,nope\n";
        $page = $this->actingAs($this->owner)->post('/pos/accounts/import/check', ['entry_on' => '2026-12-01', 'file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])->assertOk()->assertSee('3 ready, 4 to fix')->assertSee('already have an account');
        preg_match('/name="key" value="([^"]+)"/', $page->getContent(), $m);
        $this->post('/pos/accounts/import', ['key' => $m[1]])->assertRedirect('/pos/accounts');
        $this->post('/pos/accounts/import', ['key' => $m[1]])->assertSessionHasErrors('file');
        $by = Accounts::query($this->shop)->get()->keyBy('name');
        $this->assertSame([120050, -30000, -1000], [$this->bal($by['New Buyer']), $this->bal($by['New Supply']), $this->bal($by['Both Ltd'])]);
        $this->assertTrue($by['Both Ltd']->ra_customer_id && $by['Both Ltd']->ra_po_supplier_id);
        $this->get('/pos/accounts/import/example')->assertOk();
    }

    public function test_invoice_pdf_excel_email_whatsapp_and_link(): void
    {
        $this->stock(1, 2);
        $this->actingAs($this->owner)->post('/pos/accounts/wording', ['bank_details' => "Test Bank\n00-00-00", 'invoice_terms' => 'Pay in 7 days', 'receipt_terms' => 'Keep this receipt', 'show_balance' => 1])->assertSessionHasNoErrors();
        $a = $this->add('Buyer (Ltd) £', 'customer', ['email' => 'buyer@example.test', 'phone' => '07000 000001']);
        $sale = $this->sell(1, (int) $a->ra_customer_id, ['pay' => 'account', 'note' => 'Box 9']);
        $this->get("/pos/sales/$sale")->assertOk()->assertSee('Test Bank')->assertSee('Keep this receipt')->assertSee('Balance after this sale');
        $pdf = Invoices::pdf($this->shop, $sale);
        $this->assertStringStartsWith('%PDF-1.4', $pdf); $this->assertStringEndsWith('%%EOF', $pdf);
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $z);
        $text = implode('', array_map('gzuncompress', $z[1]));
        foreach ([$this->imei(1), 'Buyer \(Ltd\) '.chr(163), 'Test Bank', 'Pay in 7 days', 'Box 9', 'New balance', chr(163).'150.00'] as $w) $this->assertStringContainsString($w, $text);
        [$heads, $rows] = Invoices::rows($this->shop, $sale);
        $this->assertSame(['Apple', 'iPhone 13', '128GB', 'A', 'Blue', $this->imei(1)], array_slice($rows[0], 1, 6));
        $this->get('/pos/accounts/sales?imei='.$this->imei(1).'&f[company]=buyer&f[type]=whole')->assertOk()->assertSee("#$sale")->assertSee('On account');
        $this->get('/pos/accounts/sales?imei='.$this->imei(2))->assertOk()->assertSee('No sales match');
        $this->get('/pos/accounts/sales?format=xlsx')->assertOk();
        config(['mail.default' => 'array']); Mail::purge('array');
        $box = fn () => Mail::mailer('array')->getSymfonyTransport()->messages();
        $mail = ['to' => 'buyer@example.test', 'words' => 'Hello', 'files' => 'both', 'request_key' => (string) Str::uuid()];
        $this->post("/pos/accounts/sales/$sale/email", $mail)->assertSessionHasNoErrors();
        $this->post("/pos/accounts/sales/$sale/email", $mail)->assertSessionHasNoErrors();
        $this->assertCount(1, $box());
        $sent = $box()->first()->getOriginalMessage();
        $this->assertCount(2, $sent->getAttachments());
        $this->assertSame('shop-one@example.test', $sent->getReplyTo()[0]->getAddress());
        $this->post("/pos/accounts/sales/$sale/whatsapp", ['phone' => 'abc', 'request_key' => (string) Str::uuid()])->assertSessionHasErrors('phone');
        $to = $this->post("/pos/accounts/sales/$sale/whatsapp", ['phone' => '07000 000001', 'request_key' => (string) Str::uuid()])->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/447000000001?text=', $to);
        auth()->logout();
        $this->get(Invoices::link($sale))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(Invoices::link($sale).'0')->assertNotFound();
        $this->get("/pos/invoice-link/$sale")->assertNotFound();
        $this->travel(61)->days(); // an old link stops working
        $this->travelBack();
    }

    public function test_customers_merged_elsewhere_share_one_line_and_long_invoices_make_more_pages(): void
    {
        $this->stock(1, 80);
        $a = $this->add('First'); $b = $this->add('Second');
        $this->sell(1, (int) $a->ra_customer_id); $this->sell(2, (int) $b->ra_customer_id);
        DB::table('ra_sales')->where('ra_customer_id', $b->ra_customer_id)->update(['ra_customer_id' => $a->ra_customer_id]);
        DB::table('ra_retail_payment_accounts')->where('ra_customer_id', $b->ra_customer_id)->update(['ra_customer_id' => $a->ra_customer_id]);
        DB::table('ra_trade_accounts')->where('id', $b->id)->update(['ra_customer_id' => $a->ra_customer_id]);
        DB::table('ra_customers')->where('id', $b->ra_customer_id)->update(['merged_into_id' => $a->ra_customer_id]);
        $this->get('/pos/accounts')->assertOk()->assertDontSee('Second');
        $this->assertSame(30000, $this->bal($a));
        $url = $this->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'pay' => 'card', 'lines' => array_map(fn ($n) => ['s' => $this->imei($n), 'p' => '1'], range(3, 80)), 'expect' => 7800])->assertOk()->json('url');
        $pdf = Invoices::pdf($this->shop, (int) preg_replace('/\D+/', '', parse_url($url, PHP_URL_PATH)));
        $this->assertGreaterThan(1, preg_match_all('/\/Type \/Page /', $pdf));
        $this->assertSame(0, array_sum(array_column(Accounts::trial($this->shop), 2)));
    }
}
