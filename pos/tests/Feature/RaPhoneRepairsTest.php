<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Phones\{Accounts, PhoneStock};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Many devices in one booking, one handover for many repairs, and the repair reports. Made-up people and numbers. */
class RaPhoneRepairsTest extends TestCase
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
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "repairs-$n", 'contact_email' => "shop-$n@example.test", 'status' => 'approved']);
        return [$this->person($n, 'owner', (int) $s->id), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function person(string $n, string $role, int $shop): User
    {
        return User::forceCreate(['name' => "Person $n", 'email' => "repairs-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $shop, 'ra_role' => $role, 'ra_status' => 'active']);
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


    private function book(array $items, array $d = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->owner)->postJson('/pos/phones/repairs/new', $d + ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'name' => 'Harbour Mobiles', 'phone' => '07700900123', 'items' => $items]);
    }

    private function item(int $n, string $cost, array $d = []): array
    {
        return $d + ['make' => 'Apple', 'model' => 'iPhone 1'.$n, 'imei' => $this->imei($n), 'fault' => 'Cracked screen', 'cost' => $cost, 'warranty' => 30];
    }

    private function hand(array $charges, int $expect, array $d = []): \Illuminate\Testing\TestResponse
    {
        $items = []; foreach ($charges as $id => $c) $items[] = ['id' => $id, 'charge' => $c, 'outcome' => 'repaired'];
        return $this->actingAs($this->owner)->postJson('/pos/phones/repairs/handover', $d + ['request_key' => (string) Str::uuid(), 'items' => $items, 'receiver' => 'Sam Lee', 'method' => 'customer_collection', 'checked' => true, 'pay' => 'cash', 'expect' => $expect, 'expect_back' => 0]);
    }

    public function test_a_bag_of_devices_is_booked_once_with_a_ticket_and_label_each(): void
    {
        config(['ra_aftercare.passcodes_enabled' => true]);
        $key = (string) Str::uuid();
        $items = [$this->item(1, '40', ['pin' => '1234']), $this->item(2, '55.50', ['due' => now('Europe/London')->addDay()->format('Y-m-d'), 'note' => 'Case left with it']), $this->item(3, '')];
        $url = $this->book($items, ['request_key' => $key, 'note' => 'Blue bag'])->assertOk()->json('url');
        $this->book($items, ['request_key' => $key])->assertOk()->assertJson(['url' => $url]);
        $t = DB::table('ra_repairs')->orderBy('id')->get();
        $this->assertSame([[4000, 5550, 0], [30, 30, 30], 1], [$t->pluck('quote_pence')->map(fn ($v) => (int) $v)->all(), $t->pluck('warranty_days')->map(fn ($v) => (int) $v)->all(), $t->pluck('ra_customer_id')->unique()->count()]);
        $a = DB::table('ra_repair_device_access')->first();
        $this->assertSame('pin', $a->kind); $this->assertStringNotContainsString('1234', $a->secret_encrypted);
        $this->get($url)->assertOk()->assertSee('RA-R'.$t[0]->id)->assertSee('Blue bag')->assertDontSee('1234 ');
        $this->get($url.'/print')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post('/pos/phones/repairs/labels', ['repairs' => $t->pluck('id')->implode(','), 'layout' => 'roll_50x25'])->assertOk()->assertSee('RA-R'.$t[2]->id);
        $this->get('/pos/phones/repairs')->assertOk()->assertSee('Harbour Mobiles')->assertSee('£55.50');
        $this->get('/pos/phones/repairs/customers')->assertOk()->assertSee('In the shop');
        $this->get('/pos/phones/repairs/scan?q=ra-r'.$t[1]->id)->assertRedirect('/pos/repairs/'.$t[1]->id);
        $this->get('/pos/phones/repairs/scan?q='.$this->imei(3))->assertRedirect('/pos/repairs/'.$t[2]->id);
        $this->get('/pos/phones/repairs/scan?q=RA-R999')->assertOk()->assertSee('No repair has');
        foreach ([['model' => ''], ['fault' => ''], ['cost' => 'lots']] as $no) $this->book([$no + $this->item(4, '5')])->assertStatus(422);
        $this->assertSame(3, DB::table('ra_repairs')->count());
        $this->book([$this->item(5, '5')], ['name' => 'harbour mobiles', 'phone' => '07700 900123'])->assertOk();
        $this->book([$this->item(6, '5')], ['name' => 'Somebody Else'])->assertStatus(422)->assertSee('already saved');
        $this->assertSame([4, 1], [DB::table('ra_repairs')->count(), DB::table('ra_customers')->where('name', 'like', '%arbour%')->count()]);
        config(['ra_phone_trade.shops' => 'all']);
        $this->actingAs($this->other)->get($url)->assertNotFound();
        $this->actingAs($this->other)->get('/pos/phones/repairs/scan?q=RA-R'.$t[0]->id)->assertOk()->assertSee('No repair has');
        $this->actingAs($this->person('cat', 'cashier', $this->shop))->get('/pos/phones/repairs')->assertForbidden();
    }

    public function test_many_repairs_go_back_with_one_payment(): void
    {
        $this->book([$this->item(1, '40'), $this->item(2, '60'), $this->item(3, '30')])->assertOk();
        $this->book([$this->item(4, '10')], ['name' => 'Other Person', 'phone' => '07700900999'])->assertOk();
        [$a, $b, $c, $z] = DB::table('ra_repairs')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $this->postJson('/pos/phones/repairs/handover/find', ['q' => 'RA-R'.$a])->assertOk()->assertJsonPath('rows.0.charge', 4000)->assertJsonPath('rows.0.done', false);
        $this->hand([$a => '40', $z => '10'], 5000)->assertStatus(422)->assertSee('different customers');
        $this->hand([$a => '40', $b => '60'], 9000)->assertStatus(422)->assertSee('totals changed');
        $this->hand([$a => '40'], 4000, ['checked' => false])->assertStatus(422);
        $this->assertSame([0, 0], [DB::table('ra_sales')->count(), DB::table('ra_till_extras')->count()]);
        // The third could not be fixed: its charge comes off. Postage goes on the same receipt.
        $key = (string) Str::uuid();
        $send = ['request_key' => $key, 'items' => [['id' => $a, 'charge' => '40', 'outcome' => 'repaired'], ['id' => $b, 'charge' => '55', 'outcome' => 'repaired'], ['id' => $c, 'charge' => '0', 'outcome' => 'not_repaired']], 'extra' => '5', 'extra_name' => 'Postage'];
        $this->hand([], 10000, $send)->assertOk();
        $this->hand([], 10000, $send)->assertOk();
        $s = DB::table('ra_sales')->get();
        $this->assertSame([1, 10000, 10000], [$s->count(), (int) $s[0]->total_pence, (int) $s[0]->paid_pence]);
        $this->assertSame(['collected' => 3, 'pending' => 1], DB::table('ra_repairs')->selectRaw('status, COUNT(*) as n')->groupBy('status')->orderBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());
        $this->assertSame([4000, 5500, 0], DB::table('ra_repair_handovers')->orderBy('ra_repair_id')->pluck('amount_due_pence')->map(fn ($n) => (int) $n)->all());
        $this->assertSame([2, 'not_repaired'], [DB::table('ra_repair_sale_links')->where('ra_sale_id', $s[0]->id)->count(), DB::table('ra_phone_repairs')->where('ra_repair_id', $c)->value('outcome')]);
        $this->get('/pos/sales/'.$s[0]->id)->assertOk()->assertSee('Repair RA-R'.$a)->assertSee('Postage');
        $this->followingRedirects()->get('/pos/repairs/'.$b)->assertOk()->assertSee('Charge changed from £60.00 to £55.00');
        $this->postJson('/pos/phones/repairs/handover/find', ['q' => 'RA-R'.$a])->assertOk()->assertJsonPath('rows', [])->assertSee('already handed over');
        $this->get('/pos/phones/repairs/report/handed')->assertOk()->assertSee('Harbour Mobiles')->assertSee('£95.00')->assertSee('Not repaired');
        $this->get('/pos/phones/repairs/report/days')->assertOk()->assertSee('£95.00');
        $this->get('/pos/phones/repairs/report/customers?of=handed')->assertOk()->assertSee('Harbour Mobiles')->assertDontSee('Other Person');
        $this->get('/pos/phones/repairs?show=all')->assertOk()->assertSee('not repaired');
        $this->get('/pos/phones/repairs/customers')->assertOk()->assertSee('2 repaired, 1 not repaired');
        // The ordinary till still takes one repair a receipt.
        $this->assertSame([0, 0], [(int) DB::table('ra_stocks')->where('quantity', '<', 0)->count(), DB::table('ra_stock_movements')->count()]);
    }

    public function test_a_payment_on_account_settles_the_oldest_repairs_first(): void
    {
        $this->book([$this->item(1, '40'), $this->item(2, '60'), $this->item(3, '30')])->assertOk();
        [$a, $b, $c] = DB::table('ra_repairs')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        foreach ([[$a, '40'], [$b, '60'], [$c, '30']] as [$id, $p]) $this->hand([$id => $p], (int) $p * 100, ['pay' => 'account'])->assertOk();
        Accounts::sync($this->shop);
        $who = Accounts::query($this->shop)->where('a.ra_customer_id', DB::table('ra_repairs')->value('ra_customer_id'))->first();
        $this->assertSame(13000, $this->agree($who));
        $this->post("/pos/accounts/$who->id/money", ['direction' => 'in', 'amount' => '70', 'method' => 'bank', 'paid_on' => now()->toDateString(), 'request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id])->assertSessionHasNoErrors();
        $this->assertSame([0, 3000, 3000], DB::table('ra_sales')->orderBy('id')->pluck('id')->map(fn ($id) => (int) app(\App\Services\RaRetailTenderService::class)->current($this->shop, (int) $id, true)['balance_due_pence'])->all(), 'what is still owed on each');
        $this->assertSame(6000, $this->agree($who));
        $this->assertSame([], \App\Services\Phones\PhoneChecks::all($this->shop, [(int) $this->branch->id])['paid']['rows']);
    }

    public function test_money_already_paid_goes_back_when_the_charge_comes_off(): void
    {
        $this->book([$this->item(1, '50'), $this->item(2, '30')])->assertOk();
        [$a, $b] = DB::table('ra_repairs')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $c = (int) DB::table('ra_repairs')->value('ra_customer_id');
        // £50 taken at the till when it was booked in.
        $extra = \App\Services\Till\RaTillExtras::add($this->shop, $this->branch->id, (int) $this->owner->id, 'repair', 'Repair deposit', 5000, 0, 0, [], $a);
        $r = \Illuminate\Http\Request::create('/x', 'POST', ['branch_id' => $this->branch->id, 'customer_id' => $c, 'checkout_token' => (string) Str::uuid(), 'items' => [['product_id' => -$extra->id, 'quantity' => 1, 'serial' => '']], 'payment_method' => 'cash', 'tendered' => '50.00']);
        $r->setUserResolver(fn () => $this->owner); $this->actingAs($this->owner);
        app(\App\Http\Controllers\RaOperationsController::class)->completePhoneSale($r, ['lines' => [['p' => 5000, 'tax' => null]], 'sold_at' => null, 'charge' => 0, 'charge_name' => null, 'repairs' => true, 'extras' => []]);
        $this->hand([$a => '0', $b => '30'], 3000, ['expect_back' => 0])->assertStatus(422);
        $this->hand([$a => '20', $b => '30'], 5000, ['expect_back' => 5000])->assertStatus(422)->assertJsonValidationErrors('back_by');
        $this->assertSame([1, 0, 5000], [DB::table('ra_sales')->count(), DB::table('ra_sale_refunds')->count(), (int) DB::table('ra_repairs')->where('id', $a)->value('quote_pence')]);
        $this->hand([$a => '20', $b => '30'], 5000, ['expect_back' => 5000, 'back_by' => 'cash'])->assertOk();
        config(['ra_phone_layout.match' => (string) $this->shop, 'ra_financial.actions_enabled' => false]);
        $this->actingAs($this->owner)->get('/pos/phones/dashboard')->assertOk()->assertSee('Repair refunds')
            ->assertViewHas('over', fn ($rows) => array_sum(array_column($rows, 3)) === 5000);
        $this->assertStringContainsString('50.00', $this->get('/pos/phones/dashboard?chart=sales')->assertOk()->streamedContent());
        $this->assertSame([5000, 'completed'], [(int) DB::table('ra_sale_refunds')->value('amount_pence'), DB::table('ra_sale_refunds')->value('status')]);
        $this->assertSame([2000, 3000], array_map(fn ($id) => \App\Services\Till\RaTillExtras::repairPaid(DB::table('ra_repairs')->where('id', $id)->first()), [$a, $b]));
        $this->assertSame(0, (int) DB::table('ra_stocks')->sum('quantity'));
        $query = fn () => \App\Services\Phones\MatchedRecords::repairRefunds($this->shop, [$this->branch->id])->count();
        $this->assertSame(0, \App\Services\Phones\MatchedRecords::repairRefunds($this->shop, [])->count());
        DB::table('ra_sale_refunds')->update(['status' => 'pending']);
        $this->assertSame(0, $query());
        DB::table('ra_sale_refunds')->update(['status' => 'completed']);
        $this->assertSame(1, $query());
        // A missing repair link must not turn a general refund into a repair refund.
        DB::table('ra_till_extras')->where('ra_repair_id', $a)->update(['ra_repair_id' => null]);
        $this->assertSame(0, $query());
    }

    public function test_a_repair_can_go_on_the_customers_account_and_its_own_checks_still_hold(): void
    {
        $x = $this->add('Harbour Mobiles');
        $this->book([$this->item(1, '40'), $this->item(2, '60')], ['name' => null, 'phone' => null, 'customer_id' => (int) $x->ra_customer_id])->assertOk();
        [$a, $b] = DB::table('ra_repairs')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        DB::table('ra_repair_qc_checks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'ra_repair_id' => $a, 'recorded_by' => $this->owner->id, 'result' => 'fail', 'checks' => '{}', 'notes' => 'No sound', 'created_at' => now(), 'updated_at' => now()]);
        $this->hand([$a => '40', $b => '60'], 10000, ['pay' => 'account'])->assertStatus(422)->assertSee('quality check');
        DB::table('ra_repair_qc_checks')->update(['result' => 'pass']);
        $this->hand([$a => '40', $b => '60'], 10000, ['pay' => 'account'])->assertOk();
        $this->assertSame(10000, $this->agree($x));
        $this->assertSame(0, (int) DB::table('ra_sales')->value('paid_pence'));
        // A manager without the price tick can't take a charge off.
        $this->book([$this->item(3, '40')], ['name' => null, 'phone' => null, 'customer_id' => (int) $x->ra_customer_id])->assertOk();
        $m = $this->manager;
        DB::table('ra_branch_user')->insertOrIgnore(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'user_id' => $m->id]);
        DB::table('ra_phone_people')->insert(['user_id' => $m->id, 'ra_shop_id' => $this->shop, 'off' => json_encode(['prices', 'reports']), 'updated_by' => $this->owner->id]);
        $n = (int) DB::table('ra_repairs')->max('id');
        $this->actingAs($m)->postJson('/pos/phones/repairs/handover', ['request_key' => (string) Str::uuid(), 'items' => [['id' => $n, 'charge' => '0', 'outcome' => 'not_repaired']], 'receiver' => 'Sam Lee', 'method' => 'courier', 'checked' => true, 'expect' => 0, 'expect_back' => 0])->assertStatus(422)->assertSee('price changes');
        $this->get('/pos/phones/repairs/report/handed')->assertForbidden();
    }
}
