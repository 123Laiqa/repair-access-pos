<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** A shop asked for "New customer" at checkout, 31 Dec 2026. Synthetic data only. */
class RaCheckoutCustomerTest extends TestCase
{
    use RefreshDatabase;

    private array $a; private array $b;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_checkout_customers.shops' => 'all']);
        $this->a = $this->shop('a'); $this->b = $this->shop('b');
    }

    private function shop(string $s): array
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        $shop = DB::table('ra_shops')->insertGetId(['name' => "Sample $s", 'slug' => "sample-$s", 'contact_email' => "$s@example.test", 'status' => 'approved'] + $t);
        $branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $shop, 'name' => "Branch $s", 'is_active' => 1] + $t);
        $product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop, 'name' => 'Sample case', 'sku' => "S-$s", 'price_pence' => 1200, 'serialized' => 0, 'is_active' => 1] + $t);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'ra_product_id' => $product, 'quantity' => 5] + $t);
        $out = compact('shop', 'branch', 'product');
        foreach (['owner', 'manager', 'cashier', 'technician'] as $role) {
            $out[$role] = User::query()->forceCreate(['name' => $role, 'email' => "$role-$s@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
            if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => $branch, 'user_id' => $out[$role]->id] + $t);
        }
        return $out;
    }

    private function customer(int $shop, string $name, array $more = []): int
    {
        return DB::table('ra_customers')->insertGetId($more + ['ra_shop_id' => $shop, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function add(User $user, array $data)
    {
        return $this->actingAs($user)->postJson(route('ra.checkout.customers.create'), $data + ['customer_request_key' => (string) Str::uuid()]);
    }

    private function find(User $user, string $q): array
    {
        return $this->actingAs($user)->getJson(route('ra.checkout.customers', ['q' => $q]))->assertOk()->json('customers.*.name');
    }

    public function test_owner_manager_and_cashier_add_a_customer_with_the_usual_history_and_nobody_else_can(): void
    {
        foreach (['owner', 'manager', 'cashier'] as $i => $role) {
            $id = $this->add($this->a[$role], ['name' => " New $role ", 'phone' => "07700 90010$i", 'email' => "$role@new.test"])->assertCreated()
                ->assertJsonPath('customer.name', "New $role")->json('customer.id');
            $this->assertDatabaseHas('ra_customers', ['id' => $id, 'ra_shop_id' => $this->a['shop'], 'phone' => "07700 90010$i", 'email' => "$role@new.test"]);
            $this->assertDatabaseHas('ra_customer_record_events', ['ra_customer_id' => $id, 'event' => 'customer.created', 'actor_id' => $this->a[$role]->id]);
        }
        $this->add($this->a['technician'], ['name' => 'No'])->assertForbidden();
        $this->getJson(route('ra.checkout.customers'))->assertForbidden();
        DB::table('ra_branch_user')->where('user_id', $this->a['cashier']->id)->delete();
        $this->add($this->a['cashier'], ['name' => 'No'])->assertForbidden();
        auth()->logout();
        $this->getJson(route('ra.checkout.customers'))->assertUnauthorized();
        $this->assertSame(3, DB::table('ra_customers')->count());
    }

    /** Owner, 31 Dec 2026: "More" for notes and a few more things. */
    public function test_more_saves_notes_address_and_how_they_heard_and_can_be_skipped(): void
    {
        $source = array_key_first(\App\Services\Customers\RaCustomerSources::choices($this->a['shop']));
        $id = $this->add($this->a['cashier'], ['name' => 'More Person', 'notes' => "Likes a call\nfirst", 'address' => "1 Sample Street\nSampletown", 'customer_source' => $source])->assertCreated()
            ->assertJsonMissingPath('customer.notes')->json('customer.id');
        $this->assertDatabaseHas('ra_customers', ['id' => $id, 'notes' => "Likes a call\nfirst", 'address' => "1 Sample Street\nSampletown", 'first_source' => $source]);
        $plain = $this->add($this->a['cashier'], ['name' => 'Quick Person', 'notes' => '', 'address' => '', 'customer_source' => ''])->assertCreated()->json('customer.id');
        $this->assertDatabaseHas('ra_customers', ['id' => $plain, 'notes' => null, 'address' => null, 'first_source' => null]);
        // Website and App are set only by a checked account, and long text is refused.
        foreach ([['customer_source' => 'website'], ['customer_source' => 'nope'], ['notes' => str_repeat('x', 2001)], ['address' => str_repeat('x', 2001)]] as $bad)
            $this->add($this->a['cashier'], ['name' => 'Bad'] + $bad)->assertStatus(422)->assertJsonValidationErrors(array_key_first($bad));
        $this->assertSame(2, DB::table('ra_customers')->count());
        $this->actingAs($this->a['cashier'])->get('/pos/checkout')->assertOk()->assertSee('id="rc-more" hidden', false)->assertSee('<option value="'.$source.'">', false);
    }

    public function test_a_known_phone_or_email_offers_that_customer_and_saves_nothing(): void
    {
        $id = $this->customer($this->a['shop'], 'Pat Sample', ['phone' => '07700 900222', 'email' => 'Pat@Example.test']);
        $this->add($this->a['cashier'], ['name' => 'Patricia', 'phone' => '07700-900222'])->assertStatus(409)
            ->assertJsonPath('matches.0.id', $id)->assertJsonPath('matches.0.name', 'Pat Sample')->assertJsonPath('matches.0.matched', ['phone']);
        $this->add($this->a['cashier'], ['name' => 'Patricia', 'email' => 'pat@example.test'])->assertStatus(409)->assertJsonPath('matches.0.matched', ['email']);
        // The review step of the Customers page cannot be skipped from here.
        $this->add($this->a['cashier'], ['name' => 'Patricia', 'phone' => '07700900222', 'duplicate_confirmed' => 1, 'duplicate_review' => 'x', 'duplicate_reason' => 'Because I say so'])->assertStatus(422);
        $this->assertSame(1, DB::table('ra_customers')->count());
        // The same contact in another shop is a different customer, and is never shown.
        $this->add($this->b['cashier'], ['name' => 'Pat Elsewhere', 'phone' => '07700 900222'])->assertCreated();
        $this->assertSame(['Pat Elsewhere'], $this->find($this->b['cashier'], 'Pat'));
        $this->assertSame(['Pat Sample'], $this->find($this->a['cashier'], 'Pat'));
    }

    public function test_pressing_save_twice_saves_one_customer_and_mistakes_are_explained(): void
    {
        $key = (string) Str::uuid();
        $first = $this->add($this->a['owner'], ['name' => 'Once', 'phone' => '07700 900333', 'customer_request_key' => $key])->assertCreated()->json('customer.id');
        $this->add($this->a['owner'], ['name' => 'Once', 'phone' => '07700 900333', 'customer_request_key' => $key])->assertOk()->assertJsonPath('customer.id', $first);
        $this->assertSame(1, DB::table('ra_customers')->count());
        $this->add($this->a['owner'], ['name' => ''])->assertStatus(422)->assertJsonPath('errors.name.0', 'Enter the customer’s name.');
        $this->add($this->a['owner'], ['name' => 'X', 'email' => 'nope'])->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_search_finds_by_name_or_phone_and_leaves_out_records_that_are_not_people_to_sell_to(): void
    {
        $s = $this->a['shop'];
        $this->customer($s, 'Ann Sample', ['phone' => '07700 900 444']);
        $this->customer($s, 'Bob 100% Sample', ['phone' => '+44 7700 900555']);
        $this->customer($s, 'Merged into customer #1', ['merged_into_id' => 1]);
        $this->customer($s, 'Erased customer 9', ['erased_at' => now()]);
        $walk = $this->customer($s, 'Walk-in customer');
        DB::table('ra_counter_walk_in_customers')->insert(['ra_shop_id' => $s, 'ra_customer_id' => $walk, 'created_at' => now(), 'updated_at' => now()]);
        $u = $this->a['cashier'];
        $this->assertSame(['Ann Sample', 'Bob 100% Sample'], $this->find($u, ''));
        $this->assertSame(['Ann Sample'], $this->find($u, 'ann'));
        foreach (['07700900444', '+44 7700 900444', '900 444'] as $q) $this->assertSame(['Ann Sample'], $this->find($u, $q), $q);
        $this->assertSame(['Bob 100% Sample'], $this->find($u, '07700 900555'));
        $this->assertSame(['Bob 100% Sample'], $this->find($u, '%'));
        $this->assertSame([], $this->find($u, 'Merged'));
        $this->actingAs($u)->get('/pos/checkout')->assertOk()->assertDontSee('Erased customer 9')->assertDontSee('Merged into customer');
        for ($i = 0; $i < 21; $i++) $this->customer($s, "Many $i");
        $this->getJson(route('ra.checkout.customers', ['q' => 'Many']))->assertOk()->assertJsonCount(20, 'customers')->assertJsonPath('more', true);
    }

    public function test_every_layout_has_the_buttons_and_a_plain_walk_in_choice(): void
    {
        config(['ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => 'all']);
        DB::table('ra_shops')->update(['menu_style' => 'starter_retail']);
        $check = function (string $where) {
            $html = $this->actingAs($this->a['cashier'])->get('/pos/checkout')->assertOk()->getContent();
            foreach (['data-cust="new"', 'data-cust="find" aria', '<dialog id="ra-cust"', '<option value="">Walk-in customer</option>'] as $has) $this->assertSame(1, substr_count($html, $has), "$where $has");
            $this->assertStringNotContainsString('+ Add customer', $html, $where);
        };
        config(['ra_layouts.simple_checkout' => false]); $check('earlier layout');
        config(['ra_layouts.simple_checkout' => true]); $check('standard');
        foreach (array_keys(config('ra_layouts.list')) as $key) {
            DB::table('ra_shop_layouts')->updateOrInsert(['ra_shop_id' => $this->a['shop']], ['layout' => $key, 'edition' => 2, 'menus' => '[]', 'created_at' => now(), 'updated_at' => now()]);
            $check($key);
        }
    }

    public function test_the_new_customer_goes_on_the_sale_and_stays_chosen_after_an_error_in_a_shop_with_many_customers(): void
    {
        $t = ['created_at' => now(), 'updated_at' => now()];
        DB::table('ra_customers')->insert(array_map(fn ($i) => ['ra_shop_id' => $this->a['shop'], 'name' => "Aa $i"] + $t, range(1, 400)));
        $id = $this->add($this->a['cashier'], ['name' => 'Zed Sample', 'phone' => '07700 900666'])->json('customer.id');
        $sale = ['branch_id' => $this->a['branch'], 'customer_id' => $id, 'items' => [['product_id' => $this->a['product'], 'quantity' => 1]], 'payment_method' => 'cash', 'checkout_token' => (string) Str::uuid()];
        $this->from('/pos/checkout')->followingRedirects()->post(route('ra.checkout.complete'), ['cash_tendered' => '1.00', 'tendered' => '1.00'] + $sale)
            ->assertSee('<option value="'.$id.'" selected>', false);
        $this->assertSame(0, DB::table('ra_sales')->count());
        $this->post(route('ra.checkout.complete'), ['payment_method' => 'card_recorded'] + $sale)->assertSessionHasNoErrors();
        $this->assertSame($id, (int) DB::table('ra_sales')->value('ra_customer_id'));
        // A saved cart keeps the new customer too.
        $this->post(route('ra.checkout.drafts.save'), $sale)->assertSessionHasNoErrors();
        $this->get(route('ra.checkout', ['draft' => DB::table('ra_checkout_drafts')->value('id')]))->assertOk()->assertSee('<option value="'.$id.'" selected>', false);
    }

    public function test_an_exchange_keeps_its_original_customer_and_a_walk_in_exchange_can_add_one(): void
    {
        config(['ra_financial.actions_enabled' => true]);
        $sale = function (array $more) {
            $this->actingAs($this->a['manager'])->post(route('ra.checkout.complete'), $more + ['branch_id' => $this->a['branch'], 'items' => [['product_id' => $this->a['product'], 'quantity' => 1]], 'payment_method' => 'card_recorded', 'checkout_token' => (string) Str::uuid()])->assertSessionHasNoErrors();
            return (int) DB::table('ra_sales')->max('id');
        };
        $named = $this->customer($this->a['shop'], 'Original Sample');
        $return = \Tests\Support\ReturnedSale::make($sale(['customer_id' => $named]), $this->a['manager']->id);
        $this->get(route('ra.checkout', ['original_return_id' => $return]))->assertOk()->assertSee('Original customer')->assertSee('<option value="'.$named.'" selected>', false)
            ->assertDontSee('data-cust="new"', false)->assertDontSee('id="ra-cust"', false)->assertDontSee('Walk-in customer');

        $return = \Tests\Support\ReturnedSale::make($sale([]), $this->a['manager']->id);
        $this->get(route('ra.checkout', ['original_return_id' => $return]))->assertOk()->assertSee('data-cust="new"', false)->assertSee('<option value="">Walk-in customer</option>', false);
        $id = $this->add($this->a['manager'], ['name' => 'Exchange Sample'])->assertCreated()->json('customer.id');
        $replacement = $sale(['customer_id' => $id, 'original_return_id' => $return]);
        $this->assertDatabaseHas('ra_retail_exchanges', ['ra_sale_return_id' => $return, 'replacement_sale_id' => $replacement]);
        $this->assertSame($id, (int) DB::table('ra_sales')->where('id', $replacement)->value('ra_customer_id'));
    }

    public function test_only_a_listed_shop_gets_it_and_every_other_checkout_is_as_it_was(): void
    {
        $this->assertSame('0', (require config_path('ra_checkout_customers.php'))['shops']);
        $this->customer($this->b['shop'], 'Erased customer 9', ['erased_at' => now()]);
        config(['ra_starter_menus.enabled' => true, 'ra_layouts.repair_shops' => 'all', 'ra_checkout_customers.shops' => ' '.$this->a['shop'].', 999']);
        DB::table('ra_shops')->update(['menu_style' => 'starter_retail']);
        $page = fn () => $this->actingAs($this->b['cashier'])->get('/pos/checkout')->assertOk()->assertDontSee('data-cust="new"', false)->assertDontSee('id="ra-cust"', false)->assertSee('Erased customer 9');
        foreach ([true, false] as $simple) { config(['ra_layouts.simple_checkout' => $simple]); $page()->assertSee('<option value="">Walk-in / no customer</option>', false); }
        config(['ra_layouts.simple_checkout' => true]);
        DB::table('ra_shop_layouts')->insert(['ra_shop_id' => $this->b['shop'], 'layout' => 'till', 'edition' => 2, 'menus' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $page()->assertSee('<option value="">+ Add customer</option>', false);
        $this->add($this->b['cashier'], ['name' => 'No'])->assertNotFound();
        $this->getJson(route('ra.checkout.customers'))->assertNotFound();
        $this->add($this->a['cashier'], ['name' => 'Yes'])->assertCreated();
        foreach (['0', '', '9'.$this->a['shop']] as $off) { config(['ra_checkout_customers.shops' => $off]); $this->add($this->a['cashier'], ['name' => 'No'])->assertNotFound(); }
    }
}
