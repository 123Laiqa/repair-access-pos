<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\Customers\RaCustomerGroups as G;
use App\Services\Customers\RaRepeatBills;
use App\Services\Customers\RaStoreCredit as C;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Customer groups, list filters, store credit, own payment methods, invoice cards and repeat bills. Synthetic data only. */
class RaCustomerGroupsTest extends TestCase
{
    use RefreshDatabase;

    private const ON = ['customer-groups', 'invoice-tools', 'store-credit', 'repeat-bills', 'gift-cards', 'till-extras', 'price-lists', 'trade-credit', 'shop-reports'];
    private int $shop; private RaBranch $a; private User $owner; private User $cashier; private int $case; private int $film; private int $ann; private int $bob;

    protected function setUp(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED=true'); putenv('RA_TRADE_CREDIT=true');
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        [$this->shop, $this->owner, $this->a] = $this->make('grp');
        $this->cashier = User::create(['name' => 'Grp Cashier', 'email' => 'grp-c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $this->cashier->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->case = $this->product('CASE', 1000, 'Cases'); $this->film = $this->product('FILM', 2000, 'Films');
        $this->ann = $this->customer('Ann Sample', '07000000001'); $this->bob = $this->customer('Bob Sample', null);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        putenv('RA_FINANCIAL_ACTIONS_ENABLED'); putenv('RA_TRADE_CREDIT');
        parent::tearDown();
    }

    private function make(string $slug): array
    {
        $s = RaShop::create(['name' => ucfirst($slug), 'slug' => $slug, 'contact_email' => $slug.'@example.test', 'status' => 'approved']);
        $o = User::create(['name' => ucfirst($slug).' Owner', 'email' => $slug.'-o@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        foreach (self::ON as $f) DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $s->id, 'feature' => $f], ['enabled' => true]);
        return [$s->id, $o, RaBranch::create(['ra_shop_id' => $s->id, 'name' => ucfirst($slug).' One', 'is_active' => true])];
    }

    private function off(string $f): void { DB::table('ra_feature_preferences')->where('ra_shop_id', $this->shop)->where('feature', $f)->delete(); }

    private function product(string $sku, int $price, string $cat): int
    {
        $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => $sku, 'name' => 'Sample '.$sku, 'category' => $cat, 'price_pence' => $price, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $id, 'quantity' => 50, 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    private function customer(string $name, ?string $phone, ?int $shop = null): int
    {
        return DB::table('ra_customers')->insertGetId(['ra_shop_id' => $shop ?? $this->shop, 'name' => $name, 'phone' => $phone, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sell(array $d = [], ?int $product = null)
    {
        return $this->post('/pos/checkout', $d + ['checkout_token' => (string) Str::uuid(), 'branch_id' => $this->a->id, 'payment_method' => 'cash', 'tendered' => '100.00', 'items' => [['product_id' => $product ?? $this->case, 'quantity' => 1]]]);
    }

    private function sale(): object { return DB::table('ra_sales')->latest('id')->first(); }

    private function group(array $d = [], ?int $id = null)
    {
        return $this->post('/pos/customer-groups'.($id ? '/'.$id : ''), $d + ['name' => 'Trade', 'prices' => 'discount', 'percent' => '10', 'category' => ['films' => '25']]);
    }

    public function test_everything_is_off_until_switched_on(): void
    {
        foreach (['customer-groups', 'invoice-tools', 'store-credit', 'repeat-bills'] as $f) $this->off($f);
        foreach (['customer-groups', 'payment-methods', 'invoices-export', 'store-credit', 'repeat-bills'] as $p) $this->get('/pos/'.$p)->assertForbidden();
        $this->get('/pos/checkout')->assertOk()->assertDontSee('value="store_credit"', false)->assertDontSee('ra-credit-box"', false);
        $this->get('/pos/customers')->assertOk()->assertDontSee('Found us through');
        $this->get('/pos/invoices')->assertOk()->assertDontSee('Sales at a glance');
        $this->sell(['payment_method' => 'store_credit', 'customer_id' => $this->ann])->assertSessionHasErrors('payment_method');
        // New shops start with them off.
        $s = RaShop::create(['name' => 'New', 'slug' => 'newone', 'contact_email' => 'n@example.test', 'status' => 'approved']);
        foreach (['customer-groups', 'invoice-tools', 'store-credit', 'repeat-bills'] as $f) $this->assertFalse(\App\Support\RaShopFeatures::allows($s->id, $f));
    }

    public function test_group_prices_by_category_reach_the_till(): void
    {
        $this->group()->assertSessionHasNoErrors();
        $id = DB::table('ra_customer_groups')->value('id');
        $this->get('/pos/customer-groups')->assertOk()->assertSee('10% off, 1 category different');
        $this->get('/pos/customer-groups/'.$id)->assertOk()->assertSee('value="25"', false);
        $this->group()->assertSessionHasErrors('name');
        $this->group(['name' => 'Silly', 'percent' => '91'])->assertSessionHasErrors('percent');
        $this->post('/pos/customer-groups/assign', ['customer' => $this->ann, 'to' => $id])->assertSessionHasNoErrors();
        $this->sell(['customer_id' => $this->ann])->assertSessionHasNoErrors(); $this->assertSame(900, (int) $this->sale()->total_pence);
        $this->sell(['customer_id' => $this->ann], $this->film); $this->assertSame(1500, (int) $this->sale()->total_pence);
        $this->sell(['customer_id' => $this->bob]); $this->assertSame(1000, (int) $this->sale()->total_pence);
        // Their own list wins over the group's; switching the group off brings normal prices back.
        $own = DB::table('ra_price_lists')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Half', 'basis' => 'retail', 'adjust_bps' => -5000, 'rounding' => 'none', 'active' => true, 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_customers')->where('id', $this->ann)->update(['price_list_id' => $own]);
        $this->sell(['customer_id' => $this->ann]); $this->assertSame(500, (int) $this->sale()->total_pence);
        DB::table('ra_customers')->where('id', $this->ann)->update(['price_list_id' => null]);
        $this->group(['percent' => '10'], $id)->assertSessionHasNoErrors(); // the "on" box is not ticked
        $this->sell(['customer_id' => $this->ann]); $this->assertSame(1000, (int) $this->sale()->total_pence);
    }

    public function test_only_this_shops_owner_or_manager_manages_groups(): void
    {
        $this->group(); $id = DB::table('ra_customer_groups')->value('id');
        [$s2, $o2] = $this->make('two'); $theirs = $this->customer('Other', null, $s2);
        $this->post('/pos/customer-groups/assign', ['customer' => $theirs, 'to' => $id])->assertNotFound();
        $this->group(['name' => 'X', 'bill_to_customer_id' => $theirs])->assertSessionHasErrors('bill_to_customer_id');
        $this->actingAs($o2); $this->get('/pos/customer-groups/'.$id)->assertNotFound(); $this->group(['name' => 'Mine'], $id)->assertNotFound();
        $this->post('/pos/customer-groups/assign', ['customer' => $theirs, 'to' => $id])->assertSessionHasErrors('group');
        $this->get('/pos/store-credit/'.$this->ann)->assertNotFound(); $this->getJson('/pos/store-credit/balance?customer='.$this->ann)->assertNotFound();
        $this->actingAs($this->cashier); $this->get('/pos/customer-groups')->assertForbidden(); $this->get('/pos/customer-groups/export')->assertForbidden(); $this->get('/pos/invoices-export')->assertForbidden();
        $this->post('/pos/store-credit/'.$this->ann, ['amount' => '5', 'way' => 'add', 'note' => 'nope', 'branch_id' => $this->a->id, 'key' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_filters_bulk_change_and_export_use_the_same_list(): void
    {
        $this->group(); $id = DB::table('ra_customer_groups')->value('id');
        $this->sell(['customer_id' => $this->ann]);
        $this->get('/pos/customers?bought=30')->assertOk()->assertSee('Ann Sample')->assertDontSee('Bob Sample');
        $this->get('/pos/customers?bought=never')->assertSee('Bob Sample')->assertDontSee('Ann Sample');
        $this->get('/pos/customers?contact=none')->assertSee('Bob Sample')->assertDontSee('Ann Sample');
        $this->post('/pos/customer-groups/assign', ['to' => $id, 'expect' => 2, 'contact' => 'phone'])->assertSessionHasErrors('to'); // one person, not two
        $this->post('/pos/customer-groups/assign', ['to' => $id, 'expect' => 1, 'contact' => 'phone'])->assertSessionHasNoErrors();
        $this->assertSame([$id], DB::table('ra_customers')->whereNotNull('ra_customer_group_id')->pluck('ra_customer_group_id')->all());
        $this->get('/pos/customers?group='.$id)->assertSee('Ann Sample')->assertDontSee('Bob Sample');
        DB::table('ra_customers')->where('id', $this->bob)->update(['name' => '=HYPERLINK("x")', 'phone' => '+44 7700 900000']);
        $csv = $this->get('/pos/customer-groups/export?group=none')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv); $this->assertStringContainsString('+44 7700 900000', $csv); $this->assertStringNotContainsString("'+44", $csv); $this->assertStringNotContainsString('Ann', $csv);
        $this->get('/pos/customer-records/'.$this->ann)->assertOk()->assertSee('Group and store credit')->assertSee('<option value="'.$id.'" selected', false);
    }

    private function credit(int $c, string $amount, string $way = 'add', ?string $key = null)
    {
        return $this->post('/pos/store-credit/'.$c, ['amount' => $amount, 'way' => $way, 'note' => 'Sorry for the wait', 'branch_id' => $this->a->id, 'key' => $key ?? (string) Str::uuid()]);
    }

    public function test_store_credit_is_added_once_spent_and_never_goes_below_zero(): void
    {
        $this->sell(['payment_method' => 'store_credit', 'customer_id' => $this->ann])->assertSessionHasErrors('payment_method');
        $this->sell(['payment_method' => 'store_credit'])->assertSessionHasErrors('customer_id');
        $key = (string) Str::uuid();
        $this->credit($this->ann, '12.50', 'add', $key)->assertSessionHasNoErrors(); $this->credit($this->ann, '12.50', 'add', $key);
        $this->assertSame(1250, C::balance($this->shop, $this->ann));
        $this->credit($this->ann, '20', 'take')->assertSessionHasErrors('amount'); $this->credit($this->ann, '5001')->assertSessionHasErrors();
        $this->credit($this->ann, '2.50', 'take')->assertSessionHasNoErrors();
        $this->getJson('/pos/store-credit/balance?customer='.$this->ann)->assertExactJson(['pence' => 1000]);
        $this->get('/pos/checkout')->assertOk()->assertSee('value="store_credit"', false);
        // £20 film: £10 credit, the rest by card. Sending it again makes no second sale.
        $d = ['payment_method' => 'store_credit', 'customer_id' => $this->ann, 'checkout_token' => (string) Str::uuid()];
        $this->sell($d, $this->film)->assertSessionHasErrors('rest_method');
        $this->sell($d + ['rest_method' => 'card_recorded'], $this->film)->assertSessionHasNoErrors();
        $this->sell($d + ['rest_method' => 'card_recorded'], $this->film)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_sales')->count()); $this->assertSame(0, C::balance($this->shop, $this->ann));
        $this->assertSame(['gift_card' => 1000, 'card_recorded' => 1000], DB::table('ra_payments')->pluck('amount_pence', 'method')->map(fn ($v) => (int) $v)->all());
        $this->get('/pos/invoices/'.$this->sale()->id)->assertOk()->assertSee('Store credit');
        $this->get('/pos/store-credit/'.$this->ann)->assertOk()->assertSee('Spent')->assertSee('Sorry for the wait');
        // It is not a gift card anyone can look up.
        $this->assertStringNotContainsString('CRED', $this->getJson('/pos/gift-cards')->getContent());
    }

    public function test_a_return_can_be_refunded_to_store_credit(): void
    {
        $this->sell(['customer_id' => $this->ann])->assertSessionHasNoErrors(); $sale = $this->sale();
        $id = $this->approved($sale);
        $this->get('/pos/returns')->assertOk()->assertSee('Store credit for this customer');
        $this->postJson("/pos/returns/$id/refund-request", ['method' => 'store_credit', 'amount_pence' => 1000, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->assertSame(0, C::balance($this->shop, $this->ann));
        $rid = DB::table('ra_sale_refunds')->value('id');
        $this->postJson('/pos/refunds/'.$rid.'/complete', ['settlement_reference' => 'CREDIT-1', 'settlement_evidence' => 'Added to their store credit', 'confirmed_externally' => '1'])->assertOk();
        $this->assertSame(1000, C::balance($this->shop, $this->ann));
        $this->get('/pos/invoices/'.$sale->id)->assertOk()->assertDontSee('Requires review');
        // A sale with no customer has nobody to credit.
        $this->sell(); $id = $this->approved($this->sale());
        $this->postJson("/pos/returns/$id/refund-request", ['method' => 'store_credit', 'amount_pence' => 1000, 'idempotency_key' => (string) Str::uuid()])->assertStatus(409);
    }

    private function approved(object $sale): int
    {
        $line = DB::table('ra_sale_lines')->where('ra_sale_id', $sale->id)->first();
        $this->post('/pos/returns', ['sale_id' => $sale->id, 'reason' => 'Unwanted', 'reason_category' => 'unwanted', 'receipt_verified' => '1', 'items' => [['sale_line_id' => $line->id, 'quantity' => 1]]])->assertRedirect();
        $r = DB::table('ra_sale_returns')->latest('id')->first(); $rl = DB::table('ra_sale_return_lines')->where('ra_sale_return_id', $r->id)->first();
        $this->post('/pos/returns/lines/'.$rl->id.'/condition', ['condition' => 'good', 'notes' => 'ok'])->assertRedirect();
        $this->post('/pos/returns/'.$r->id.'/approve', ['condition_verified' => '1'])->assertRedirect();
        return (int) $r->id;
    }

    public function test_own_payment_methods_cards_and_export(): void
    {
        $this->post('/pos/payment-methods', ['name' => 'Sample Finance', 'counts_as' => 'bank_transfer_recorded'])->assertSessionHasNoErrors();
        $this->post('/pos/payment-methods', ['name' => 'Cash', 'counts_as' => 'card_recorded'])->assertSessionHasErrors('name');
        $id = DB::table('ra_payment_methods')->value('id');
        $this->get('/pos/checkout')->assertOk()->assertSee('Sample Finance');
        $this->sell(['payment_method' => 'm'.$id, 'customer_id' => $this->ann])->assertSessionHasNoErrors(); $sale = $this->sale();
        $this->assertSame('bank_transfer_recorded', $sale->payment_method); $this->assertSame('bank_transfer_recorded', DB::table('ra_payments')->value('method'));
        foreach (['/pos/invoices/'.$sale->id, '/pos/sales/'.$sale->id] as $p) $this->get($p)->assertOk()->assertSee('Sample Finance');
        $this->sell(['payment_method' => 'm999'])->assertSessionHasErrors('payment_method');
        $this->sell(); $r = $this->approved($this->sale());
        $this->postJson("/pos/returns/$r/refund-request", ['method' => 'cash', 'amount_pence' => 1000, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->get('/pos/invoices')->assertOk()->assertSee('Sales at a glance')->assertSee('£20.00');
        $this->get('/pos/invoices?show=refunded')->assertOk()->assertDontSee(route('ra.invoices.show', $sale->id))->assertSee(route('ra.invoices.show', $this->sale()->id));
        $this->get('/pos/invoices?show=paid')->assertOk()->assertSee(route('ra.invoices.show', $sale->id))->assertDontSee(route('ra.invoices.show', $this->sale()->id));
        $csv = $this->get('/pos/invoices-export?show=paid')->assertOk()->streamedContent();
        $this->assertSame(2, substr_count(trim($csv), "\n") + 1); $this->assertStringContainsString('10.00', $csv);
        $this->get('/pos/reports/view/payments')->assertOk()->assertSee('Sample Finance');
        [, $o2] = $this->make('two'); $this->actingAs($o2)->sell(['payment_method' => 'm'.$id, 'branch_id' => RaBranch::where('ra_shop_id', $o2->ra_shop_id)->value('id')])->assertSessionHasErrors('payment_method');
    }

    public function test_the_groups_bill_payer_owes_for_sales_on_account(): void
    {
        $insurer = $this->customer('Sample Insurance', '07000000009');
        $this->post('/pos/credit-accounts', ['customer_id' => $insurer, 'terms_days' => 30, 'limit' => '200.00', 'block_when_overdue' => 1])->assertSessionHasNoErrors();
        $this->group(['prices' => 'none', 'terms_days' => 30, 'limit' => '150.00', 'bill_to_customer_id' => $insurer])->assertSessionHasNoErrors();
        $this->sell(['payment_method' => 'on_account', 'customer_id' => $this->ann])->assertSessionHasErrors();
        $this->post('/pos/customer-groups/assign', ['customer' => $this->ann, 'to' => DB::table('ra_customer_groups')->value('id')]);
        $this->sell(['payment_method' => 'on_account', 'customer_id' => $this->ann])->assertSessionHasNoErrors();
        $this->assertSame($this->ann, (int) $this->sale()->ra_customer_id); $this->assertSame($insurer, (int) DB::table('ra_credit_invoices')->value('ra_customer_id'));
        $this->get('/pos/credit-accounts/'.$insurer)->assertOk()->assertSee('£10.00');
        $this->get('/pos/invoices?show=owed')->assertOk()->assertSee('Ann Sample');
    }

    public function test_repeat_bills_wait_at_the_till_and_charge_nobody(): void
    {
        $this->assertSame(['2027-02-28', '2027-03-31'], [RaRepeatBills::date('2027-01-31', 'month', 1), RaRepeatBills::date('2027-01-31', 'month', 2)]);
        $today = now('Europe/London')->toDateString();
        $d = ['branch_id' => $this->a->id, 'customer_id' => $this->ann, 'name' => 'Monthly support', 'every' => 'month', 'starts_on' => $today, 'key' => (string) Str::uuid(), 'items' => [['name' => 'Support plan', 'quantity' => 2, 'price' => '15.00', 'vat' => '2000'], ['name' => '', 'price' => '']]];
        $this->get('/pos/repeat-bills/new')->assertOk();
        $this->post('/pos/repeat-bills', ['items' => []] + $d)->assertSessionHasErrors('items');
        $this->post('/pos/repeat-bills', $d)->assertSessionHasNoErrors(); $this->post('/pos/repeat-bills', $d);
        $this->assertSame([1, 1, 0], [DB::table('ra_repeat_bills')->count(), DB::table('ra_repeat_bill_runs')->count(), DB::table('ra_sales')->count()]);
        $this->assertSame(0, RaRepeatBills::run($today));
        $run = DB::table('ra_repeat_bill_runs')->value('id'); $draft = DB::table('ra_repeat_bill_runs')->value('ra_checkout_draft_id');
        $this->actingAs($this->cashier); $this->get('/pos/repeat-bills')->assertOk()->assertSee('Take payment')->assertDontSee('New repeat bill');
        $this->post("/pos/repeat-bills/due/$run/skip")->assertForbidden();
        $this->post("/pos/repeat-bills/due/$run/take")->assertRedirect(route('ra.checkout', ['draft' => $draft]));
        $this->get('/pos/checkout?draft='.$draft)->assertOk()->assertSee('Support plan');
        $extra = DB::table('ra_till_extras')->value('id');
        $this->sell(['customer_id' => $this->ann, 'draft_id' => $draft, 'items' => [['product_id' => -$extra, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(3000, (int) $this->sale()->total_pence);
        $this->get('/pos/repeat-bills')->assertSee('Nothing is due')->assertSee('Sold: see sale');
        // The next one, skipped by the owner; stopped and started without a pile of missed bills.
        $this->actingAs($this->owner); $next = DB::table('ra_repeat_bills')->value('next_on');
        $this->assertSame(1, RaRepeatBills::run($next));
        $this->post('/pos/repeat-bills/due/'.DB::table('ra_repeat_bill_runs')->max('id').'/skip')->assertSessionHasNoErrors();
        $this->get('/pos/repeat-bills')->assertSee('Skipped');
        $b = DB::table('ra_repeat_bills')->value('id');
        $this->post("/pos/repeat-bills/$b/active", ['on' => 0]); $this->assertSame(0, RaRepeatBills::run('2099-01-01'));
        $this->travel(200)->days(); $this->post("/pos/repeat-bills/$b/active", ['on' => 1])->assertSessionHasNoErrors();
        $this->assertGreaterThanOrEqual(now('Europe/London')->toDateString(), DB::table('ra_repeat_bills')->value('next_on')); $this->assertSame(2, DB::table('ra_repeat_bill_runs')->count());
        [, $o2] = $this->make('two'); $this->actingAs($o2)->post("/pos/repeat-bills/$b/active", ['on' => 0])->assertNotFound();
    }

    public function test_erasing_and_merging_customers_keeps_the_money_right(): void
    {
        $this->credit($this->ann, '4.00'); $this->credit($this->bob, '6.00'); $this->group(); $id = DB::table('ra_customer_groups')->value('id');
        G::assign($this->shop, [$this->bob], $id, $this->owner->id);
        config(['ra_platform_tools.merge_enabled' => true, 'ra_customer_comms.erasure_enabled' => true]);
        $m = new \ReflectionMethod(\App\Services\Platform\RaCustomerMerge::class, 'merge');
        $args = [$this->shop, $this->ann, $this->bob, $this->owner->id];
        $m->invokeArgs($m->isStatic() ? null : app(\App\Services\Platform\RaCustomerMerge::class), array_slice($args, 0, $m->getNumberOfParameters()));
        $this->assertSame(1000, C::balance($this->shop, $this->ann)); $this->assertSame($id, (int) DB::table('ra_customers')->where('id', $this->ann)->value('ra_customer_group_id'));
        $this->sell(['payment_method' => 'store_credit', 'customer_id' => $this->ann])->assertSessionHasNoErrors(); $this->assertSame(100, C::balance($this->shop, $this->ann)); // £9 with the group's discount
        $this->post('/pos/repeat-bills', ['branch_id' => $this->a->id, 'customer_id' => $this->ann, 'name' => 'Plan', 'every' => 'week', 'starts_on' => now()->addWeek()->toDateString(), 'key' => (string) Str::uuid(), 'items' => [['name' => 'Plan', 'quantity' => 1, 'price' => '5', 'vat' => '0']]])->assertSessionHasNoErrors();
        $this->credit($this->ann, '1.00', 'take')->assertSessionHasNoErrors(); // money still held stops an erasure
        DB::table('ra_customer_groups')->update(['bill_to_customer_id' => $this->ann]);
        \App\Services\RaCustomerErasure::erase($this->shop, $this->ann, $this->owner->id, 'REQ-1', now()->toDateString());
        $this->assertSame([0, 0], [(int) DB::table('ra_repeat_bills')->value('active'), (int) DB::table('ra_customer_groups')->value('bill_to_customer_id')]);
    }
}
