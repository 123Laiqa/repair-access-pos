<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Services\RaSearchIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Simpler screens: what comes first changes, who may do what does not. Synthetic data only. */
class RaSimplerScreensTest extends TestCase
{
    use RefreshDatabase;

    private int $shop; private RaBranch $a; private RaBranch $b; private User $owner; private int $p;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_starter_menus.enabled' => true, 'ra_layouts.enabled' => true]);
        $s = RaShop::create(['name' => 'Simple Shop', 'slug' => 'simple', 'contact_email' => 's@example.test', 'status' => 'approved']);
        $this->shop = $s->id;
        DB::table('ra_shops')->where('id', $s->id)->update(['menu_style' => 'starter_retail']);
        [$this->a, $this->b] = [RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'North', 'is_active' => true]), RaBranch::create(['ra_shop_id' => $s->id, 'name' => 'South', 'is_active' => true])];
        $this->owner = $this->user('owner');
        $this->p = $this->product('Cable');
        $this->turn(true);
    }

    private function turn(bool $on): void
    {
        DB::table('ra_feature_preferences')->updateOrInsert(['ra_shop_id' => $this->shop, 'feature' => 'simpler-screens'], ['enabled' => $on]);
    }

    private function user(string $role): User
    {
        $u = User::create(['name' => "Simple $role", 'email' => "simple-$role@example.test", 'password' => 'test-password-123456', 'ra_shop_id' => $this->shop, 'ra_role' => $role, 'ra_status' => 'active']);
        if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    private function product(string $name): int
    {
        return DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => strtoupper($name), 'name' => $name, 'price_pence' => 1299, 'cost_pence' => 200, 'vat_bps' => 2000, 'serialized' => 0, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function repair(string $status, RaBranch $b, ?int $tech = null, ?string $due = null): int
    {
        $c = DB::table('ra_customers')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Cust '.$status, 'created_at' => now(), 'updated_at' => now()]);
        return DB::table('ra_repairs')->insertGetId(['ra_shop_id' => $this->shop, 'ra_branch_id' => $b->id, 'ra_customer_id' => $c, 'created_by' => $this->owner->id, 'assigned_to' => $tech, 'device_brand' => 'Apple', 'device_model' => "Phone $status", 'fault' => 'x', 'quote_pence' => 5000, 'status' => $status, 'due_date' => $due, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_overview_puts_the_job_first_and_counts_match_the_lists(): void
    {
        $tech = $this->user('technician');
        $this->repair('ready', $this->a); $this->repair('waiting_parts', $this->b); $this->repair('waiting_approval', $this->a, $tech->id);
        $this->repair('in_progress', $this->a, null, now('Europe/London')->subDay()->toDateString()); $this->repair('collected', $this->a, null, '2020-01-01');
        $h = $this->actingAs($this->owner)->get('/pos')->assertOk()->assertSeeInOrder(['<h1>Overview</h1>', 'New sale', 'Book repair', 'Find repair', 'Receive, adjust or transfer', 'Ready to collect', 'More'], false)->assertDontSee('Stock Out')->assertDontSee('Welcome to')->getContent();
        $this->assertSame(1, substr_count($h, '<h1'));
        $this->assertMatchesRegularExpression('#need=waiting"><b>2</b>#', $h);
        $this->get('/pos/repairs?need=waiting')->assertSee('Phone waiting_parts')->assertSee('Phone waiting_approval')->assertDontSee('Phone ready')->assertSee('waiting for a part or a yes');
        $this->get('/pos/repairs?need=late')->assertSee('Phone in_progress')->assertDontSee('Phone collected');
        // A technician starts with their own jobs and only sees those counted.
        $h = $this->actingAs($tech)->get('/pos')->assertOk()->assertSee('My jobs')->assertDontSee('New sale')->assertDontSee('Book repair')->getContent();
        $this->assertMatchesRegularExpression('#need=ready"><b>0</b>.*need=waiting"><b>1</b>#s', $h);
        $this->actingAs($this->user('cashier'))->get('/pos')->assertSee('New sale')->assertDontSee('Receive, adjust or transfer')->assertDontSee('>Staff<', false);
    }

    public function test_lists_page_without_gaps_and_keep_the_filter(): void
    {
        foreach (range(1, 50) as $i) $this->product("Lead $i");
        $this->product('Other');
        $this->actingAs($this->owner);
        foreach (['/pos/products' => [20, 20, 10], '/pos/inventory' => [50]] as $url => $sizes) {
            $seen = [];
            foreach ($sizes as $i => $n) {
                $h = $this->get($url.'?q=Lead&page='.($i + 1))->assertOk()->assertDontSee('&amp;raquo;', false)->getContent();
                preg_match_all($url === '/pos/products' ? '#table-title">([^<]+)#' : '#<tr><td>(Lead \d+)</td>#', $h, $m);
                $this->assertCount($n, $m[1], $url);
                $seen = array_merge($seen, $m[1]);
                if (count($sizes) > 1) { $this->assertStringContainsString('q=Lead', substr($h, strpos($h, 'data-ra-pager'))); $this->assertSame(1, substr_count($h, 'data-ra-pager>')); }
            }
            $this->assertCount(50, array_unique($seen));
        }
        $this->get('/pos/inventory?page=2')->assertSee('51–52 of 52');
        $this->product('Lead 51');
        $this->get('/pos/inventory?q=Lead&page=2')->assertSee('51–51 of 51')->assertSee('q=Lead', false);
        $this->get('/pos/products?q=Lead&page=99')->assertOk()->assertSee('This page is empty')->assertSee('Go to page 1');
        $this->get('/pos/products?q=zzz')->assertSee('No products match')->assertSee('Clear filters');
    }

    public function test_stock_transfer_is_easy_to_find_and_moves_stock_once(): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->p, 'quantity' => 5, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner)->get('/pos/menu/stock')->assertOk()->assertSee('stock-controls#branch-transfer', false);
        $this->get('/pos/stock-controls')->assertOk()->assertSee('id="branch-transfer" tabindex="-1"', false)->assertSee('Create draft');
        $hit = collect(RaSearchIndex::for($this->owner))->firstWhere('label', 'Transfer stock');
        $this->assertStringEndsWith('/pos/stock-controls#branch-transfer', $hit['url']);
        $left = fn ($b) => (int) DB::table('ra_stocks')->where('ra_branch_id', $b->id)->where('ra_product_id', $this->p)->value('quantity');
        $this->post('/pos/stock-controls/transfer', $d = ['source_branch_id' => $this->a->id, 'destination_branch_id' => $this->b->id, 'product_id' => $this->p, 'quantity' => 2])->assertSessionHasNoErrors();
        $id = DB::table('ra_stock_transfers')->value('id');
        $this->assertSame([5, 0], [$left($this->a), $left($this->b)]);
        $this->post(route('ra.stock.transfer.receive', $id))->assertStatus(409);
        $this->post(route('ra.stock.transfer.dispatch', $id)); $this->post(route('ra.stock.transfer.dispatch', $id))->assertStatus(409);
        $this->assertSame([3, 0], [$left($this->a), $left($this->b)]);
        $this->post(route('ra.stock.transfer.receive', $id)); $this->post(route('ra.stock.transfer.receive', $id))->assertStatus(409);
        $this->assertSame([3, 2], [$left($this->a), $left($this->b)]);
        $this->assertSame(2, DB::table('ra_stock_movements')->count());
        // A manager who works in one branch can't move stock, and is told why.
        $m = $this->user('manager');
        $this->actingAs($m)->get('/pos/stock-controls')->assertSee('You need two branches');
        $this->post('/pos/stock-controls/transfer', $d)->assertForbidden();
        $this->assertNull(collect(RaSearchIndex::for($this->user('cashier')))->firstWhere('label', 'Transfer stock'));
    }

    public function test_till_repairs_customers_and_returns(): void
    {
        $this->actingAs($this->owner);
        $this->get('/pos/checkout')->assertOk()->assertSee('raSaleGate', false)->assertSee('Add an item to start');
        $this->get('/pos/repairs')->assertOk()->assertSee('Book repair')->assertSee('Advanced ticket')->assertSee('Ready to collect')->assertDontSee('New Repair');
        $this->get('/pos/repairs/fast/new')->assertOk()->assertSee('Add service to price list')->assertDontSee('Add new repair')->assertSee('data-ra-back href="'.route('ra.repairs').'"', false);
        DB::table('ra_customers')->insert(['ra_shop_id' => $this->shop, 'name' => 'Jo Sample', 'phone' => '0100 1', 'created_at' => now(), 'updated_at' => now()]);
        $other = RaShop::create(['name' => 'Else', 'slug' => 'else', 'contact_email' => 'e@example.test', 'status' => 'approved']);
        DB::table('ra_customers')->insert(['ra_shop_id' => $other->id, 'name' => 'Jo Elsewhere', 'phone' => '0100 1', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/pos/customers?q=0100')->assertOk()->assertSeeInOrder(['Find a customer', '1 customer found', 'Jo Sample'])->assertDontSee('Elsewhere')->assertSee('id="cu-form"  hidden', false);
        $this->get('/pos/customers?q=nobody')->assertSee('Add “nobody”');
        $this->from('/pos/customers')->followingRedirects()->post('/pos/customers', ['name' => '', 'phone' => '0777', 'customer_request_key' => (string) \Illuminate\Support\Str::uuid()])->assertSee('value="0777"', false)->assertDontSee('id="cu-form"  hidden', false);
        $this->get('/pos/returns')->assertOk()->assertSeeInOrder(['Find a receipt', 'Work waiting in your branches', 'History, credits, totals and policy']);
        $this->get('/pos/returns?receipt=RA-009999')->assertDontSee('Everything below is for this receipt');
        $this->actingAs($this->user('technician'))->get('/pos/customers')->assertOk()->assertDontSee('Add customer');
    }

    public function test_setup_list_follows_the_shop_and_skip_is_one_owners(): void
    {
        $this->actingAs($this->owner)->get('/pos')->assertOk()->assertSeeInOrder(['Set up your shop', '2 of 4 done', 'Continue: Staff access', 'Repair prices', 'To do']);
        $this->assertSame(0, DB::table('ra_setup_skips')->count());
        $m = $this->user('manager');
        $this->get('/pos')->assertSee('3 of 4 done')->assertSee('Continue: Repair prices');
        DB::table('ra_branch_user')->where('user_id', $m->id)->delete();
        $this->get('/pos')->assertSee('1 without a branch')->assertSee('Needs attention');
        $this->post('/pos/first-setup', ['skip' => 1])->assertRedirect(route('ra.pos').'#start');
        $this->get('/pos')->assertDontSee('Set up your shop');
        config(['ra_help_guides.enabled' => true]);
        $this->get('/pos/help')->assertOk()->assertSee('Resume shop setup')->assertSee('Contact platform support')->assertSee('Transfer stock');
        $this->post('/pos/first-setup', ['skip' => 0]);
        $this->get('/pos')->assertSee('Continue: Staff access');
        $this->actingAs($m)->get('/pos')->assertDontSee('Set up your shop');
        $this->post('/pos/first-setup', ['skip' => 1])->assertNotFound();
    }

    public function test_inventory_starts_with_the_list_and_adds_up_both_kinds_of_hold(): void
    {
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->p, 'quantity' => 8, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ra_stock_request_holds')->insert($this->fill('ra_stock_request_holds', ['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->a->id, 'ra_product_id' => $this->p, 'quantity' => 3, 'status' => 'held', 'expires_at' => now()->addHour()]));
        $row = 'data-l="On hand">%d</td><td data-l="Reserved">3</td><td data-l="Available">%d</td>';
        $h = $this->actingAs($this->owner)->get('/pos/inventory?q=cable')->assertOk()->assertSee(sprintf($row, 8, 5), false)
            ->assertSeeInOrder(['Receive stock', 'Adjust quantity', 'Transfer stock', 'Advanced', 'Stock by branch', 'Adjust quantity', 'Recent stock movements'])->getContent();
        $this->assertStringContainsString('id="adjust-stock" tabindex="-1"  hidden', $h);
        $d = ['branch_id' => $this->a->id, 'product_id' => $this->p, 'change' => 2, 'reason' => 'purchase'];
        $this->post('/pos/inventory/adjust', $d)->assertSessionHasNoErrors();
        $this->get('/pos/inventory')->assertSee(sprintf($row, 10, 7), false);
        $this->post('/pos/inventory/adjust', ['change' => -8, 'reason' => 'correction'] + $d)->assertSessionHasErrors();
        $this->assertSame(1, DB::table('ra_stock_movements')->count());
        // The branch choice narrows the stock, not the list of products; somebody else's branch is ignored.
        $this->get('/pos/inventory?branch='.$this->b->id)->assertSee('Cable')->assertSee('Not stocked here')->assertDontSee(sprintf($row, 10, 7), false);
        $this->actingAs($this->user('manager'))->get('/pos/inventory?branch='.$this->b->id)->assertSee(sprintf($row, 10, 7), false);
        $this->actingAs($this->user('cashier'))->get('/pos/inventory')->assertForbidden();
    }

    public function test_channel_prices_say_what_they_follow(): void
    {
        $this->actingAs($this->owner)->get('/pos/products')->assertSee('Website: same as retail')->assertSee('App: same as retail');
        DB::table('ra_products')->where('id', $this->p)->update(['website_price_pence' => 2800]);
        $this->get('/pos/products')->assertSee('Website £28.00')->assertSee('App: same as website');
        DB::table('ra_products')->where('id', $this->p)->update(['app_price_pence' => 2600]);
        $this->get('/pos/products')->assertSee('App £26.00');
    }

    public function test_trade_marketing_website_help_and_menu_words(): void
    {
        DB::table('ra_shops')->where('id', $this->shop)->update(['menu_style' => 'starter_both']);
        $this->actingAs($this->owner)->get('/pos/menu/trade')->assertOk()->assertSeeInOrder(['Buy wholesale', 'Find a repair provider', 'My trade jobs', 'Incoming stock']);
        $h = $this->get('/pos/trade/jobs')->assertOk()->assertSee('Nothing is agreed until')->getContent();
        $this->assertSame(1, preg_match_all('#<a class="btn[^>]*href="'.preg_quote(route('ra.trade.directory')).'"#', $h));
        $this->get('/pos/menu/marketing')->assertOk();
        config(['ra_website_setup.enabled' => true]);
        $h = $this->get('/pos/website-management')->assertOk()->assertSeeInOrder(['Manage website', 'Opening hours', 'Branches', 'Resume setup'])->getContent();
        $this->assertSame(1, substr_count($h, '<h1'));
        config(['ra_help_guides.enabled' => true]);
        $i = collect(RaSearchIndex::for($this->owner));
        $this->assertSame(route('ra.help'), $i->firstWhere('label', 'Help')['url']);
        $this->assertSame(route('ra.support'), $i->firstWhere('label', 'Contact platform support')['url']);
        $this->get('/pos/customers')->assertSee('data-ra-back href="'.route('ra.pos').'"', false);
        // Every menu word comes out whole.
        foreach (\App\Services\RaStarterMenus::section($this->owner, 'settings') as $l) $this->assertMatchesRegularExpression('/^[A-Z0-9]/', $l['text']);
        $this->actingAs($this->user('technician'))->get('/pos/help')->assertOk()->assertSee('Ask your manager')->assertDontSee('Contact platform support');
    }

    public function test_simple_sign_in_page_has_its_own_switch(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back')->assertDontSee('#1561ba');
        config(['ra_identity.simple_sign_in' => true]);
        $this->get('/login')->assertSee('<h1>Sign in</h1>', false)->assertSee('#1561ba')->assertSee('Forgot your password?');
        $h = $this->followingRedirects()->from('/login')->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong-password-1'])->getContent();
        $this->assertStringContainsString('signin-error', $h);
    }

    /** Any other column that must have a value gets a plain one. */
    private function fill(string $table, array $row): array
    {
        foreach (\Illuminate\Support\Facades\Schema::getColumns($table) as $c)
            if (!isset($row[$c['name']]) && !$c['nullable'] && $c['default'] === null && !$c['auto_increment']) $row[$c['name']] = str_contains($c['type_name'], 'date') || str_contains($c['type_name'], 'time') ? now() : 1;
        return $row;
    }

    public function test_switch_off_or_another_layout_keeps_the_screens_as_they_were(): void
    {
        foreach (['off', 'layout'] as $why) {
            $this->turn($why !== 'off');
            if ($why === 'layout') DB::table('ra_shop_layouts')->updateOrInsert(['ra_shop_id' => $this->shop], ['layout' => 'till', 'updated_at' => now()]);
            $this->actingAs($this->owner)->get('/pos')->assertOk()->assertSee('Stock Out')->assertDontSee('sx-tasks');
            $this->get('/pos/repairs')->assertSee('New Repair');
            $this->get('/pos/checkout')->assertDontSee("id='ra-sale-why'", false);
            $this->get('/pos/customers')->assertSee('id="add-customer"', false)->assertDontSee('cu-form');
            $this->get('/pos/returns')->assertSee('Return workflow')->assertDontSee('ra-return-queues');
            $this->get('/pos/menu/stock')->assertDontSee('#branch-transfer', false);
            $this->get('/pos/inventory')->assertSee('Receive or adjust stock')->assertSee('Held for online payment')->assertDontSee('iv-preview');
            $this->get('/pos/trade/jobs')->assertSee('New Trade Booking');
            $this->get('/pos/products')->assertDontSee('same as retail');
            $this->post('/pos/first-setup', ['skip' => 1])->assertNotFound();
        }
    }
}
