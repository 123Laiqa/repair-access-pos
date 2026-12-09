<?php

namespace Tests\Feature;

use App\Models\RaBranch;
use App\Models\RaShop;
use App\Models\User;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 0125 shared customer marketplace app, synthetic pilot with two shops (A and B):
 * deep link to the intended shop, discovery of the other shop, one-seller checkout routed to the
 * right POS, no overselling against the website, and no seller data crossing tenants.
 */
class RaCustomerMarketTest extends TestCase
{
    use RefreshDatabase;

    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_customer_market.enabled' => true]);
        Mail::fake();
        $this->s['a'] = $this->shop('Alpha Phones', 'alpha', [['Alpha Charger', 1500, 3], ['Alpha Cable', 800, 5]]);
        $this->s['b'] = $this->shop('Beta Mobiles', 'beta', [['Beta Charger', 1400, 2]]);
        $this->admin = User::create(['name' => 'Soft Admin', 'email' => 'sa@example.test', 'password' => 'test-password-123456', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private User $admin;

    private function shop(string $name, string $key, array $products): array
    {
        $shop = RaShop::create(['name' => $name, 'slug' => $key.'-shop', 'contact_email' => $key.'@example.test', 'status' => 'approved']);
        $branch = RaBranch::create(['ra_shop_id' => $shop->id, 'name' => $name.' High St', 'is_active' => true]);
        $owner = User::create(['name' => $name.' Owner', 'email' => $key.'-owner@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $shop->id, 'name' => 'Chargers', 'channel' => 'accessories', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $ids = [];
        foreach ($products as $i => [$pname, $price, $qty]) {
            $id = DB::table('ra_products')->insertGetId(['ra_shop_id' => $shop->id, 'sku' => strtoupper($key).'-'.$i, 'name' => $pname, 'price_pence' => $price,
                'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $shop->id, 'product_id' => $id, 'category_id' => $cat, 'channel' => 'accessories', 'brand' => 'Generic', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('ra_stocks')->insert(['ra_shop_id' => $shop->id, 'ra_branch_id' => $branch->id, 'ra_product_id' => $id, 'quantity' => $qty, 'created_at' => now(), 'updated_at' => now()]);
            $ids[] = $id;
        }
        return ['shop' => $shop, 'branch' => $branch, 'owner' => $owner, 'products' => $ids, 'slug' => $key];
    }

    private function list(string $k, bool $publish = true): void
    {
        $o = $this->s[$k]['owner'];
        $this->actingAs($o)->post('/pos/customer-app', ['display_name' => $this->s[$k]['shop']->name, 'slug' => $this->s[$k]['slug']])->assertRedirect();
        $this->actingAs($o)->post('/pos/customer-app/submit')->assertRedirect();
        if ($publish) {
            $id = DB::table('ra_app_sellers')->where('ra_shop_id', $this->s[$k]['shop']->id)->value('id');
            $this->actingAs($this->admin)->post("/admin/customer-app/$id", ['action' => 'publish'])->assertRedirect();
        }
        $this->app['auth']->forgetGuards();
    }

    private function account(string $k, string $email): int
    {
        return DB::table('ra_storefront_accounts')->insertGetId(['ra_shop_id' => $this->s[$k]['shop']->id, 'email' => $email, 'verified_at' => now()]);
    }

    private function order(string $k, int $product, int $qty, int $unit, ?string $link = null): \Illuminate\Testing\TestResponse
    {
        $body = ['key' => (string) Str::uuid(), 'type' => 'buy', 'name' => 'Sam Sample', 'email' => 'sam@example.test', 'phone' => '07000 000000',
            'terms' => true, 'method' => 'store', 'total' => $qty * $unit, 'items' => [['id' => 'stock-'.$product, 'qty' => $qty, 'price' => $unit]]];
        if ($link) $body['link'] = $link;
        return $this->postJson('/api/v1/market/sellers/'.$this->s[$k]['slug'].'/requests', $body);
    }

    public function test_everything_is_hidden_while_switched_off(): void
    {
        $this->list('a');
        config(['ra_customer_market.enabled' => false]);
        $this->getJson('/api/v1/market/sellers')->assertNotFound();
        $this->get('/s/alpha')->assertNotFound();
        $this->actingAs($this->s['a']['owner'])->get('/pos/customer-app')->assertNotFound();
    }

    public function test_listing_flow_and_draft_or_pending_sellers_are_never_listed(): void
    {
        $this->list('a', false); // pending only
        $this->getJson('/api/v1/market/sellers')->assertOk()->assertJsonCount(0, 'sellers');
        $this->getJson('/api/v1/market/sellers/alpha/catalogue')->assertNotFound();
        $this->get('/s/alpha')->assertNotFound();
        $this->actingAs($this->s['a']['owner'])->get('/pos/customer-app')->assertOk()->assertSee('Waiting for approval')->assertSee('Alpha Charger');
        // Only Soft Access can publish.
        $id = DB::table('ra_app_sellers')->where('slug', 'alpha')->value('id');
        $this->actingAs($this->s['a']['owner'])->post("/admin/customer-app/$id", ['action' => 'publish'])->assertForbidden();
        $this->actingAs($this->admin)->post("/admin/customer-app/$id", ['action' => 'publish'])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/market/sellers')->assertOk()->assertJsonPath('sellers.0.slug', 'alpha');
        $this->get('/s/alpha')->assertOk()->assertSee('Alpha Phones')->assertSee('repairaccess://seller/alpha', false);
    }

    public function test_deep_link_opens_the_intended_shop_and_the_other_shop_is_discoverable(): void
    {
        $this->list('a');
        $this->list('b');
        $this->getJson('/api/v1/market/sellers/alpha')->assertOk()->assertJsonPath('seller.name', 'Alpha Phones');
        $cat = $this->getJson('/api/v1/market/sellers/alpha/catalogue')->assertOk();
        $names = collect($cat->json('items'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Alpha Charger', 'Alpha Cable'], $names);
        $this->assertSame('alpha', $cat->json('items.0.seller.slug'));
        $this->assertSame('Alpha Phones High St', $cat->json('items.0.availability.0.branch'));
        $this->getJson('/api/v1/market/sellers?q=beta')->assertOk()->assertJsonCount(1, 'sellers')->assertJsonPath('sellers.0.slug', 'beta');
        $hits = $this->getJson('/api/v1/market/search?q=charger')->assertOk()->json('results');
        // Name or category matches from both shops; every result names its own seller.
        $this->assertEqualsCanonicalizing(['alpha', 'beta'], collect($hits)->pluck('seller.slug')->unique()->values()->all());
        foreach ($hits as $h) $this->assertStringStartsWith(ucfirst($h['seller']['slug']), $h['name']);
    }

    public function test_checkout_goes_to_the_sellers_pos_only_and_is_attributed(): void
    {
        $this->list('a');
        $this->list('b');
        $acc = $this->account('a', 'sam@example.test');
        $this->withSession(['retail.account' => $acc]);
        $res = $this->order('a', $this->s['a']['products'][0], 1, 1500, 'window-qr')->assertOk();
        $ref = $res->json('ref');
        $this->assertSame('alpha', $res->json('seller.slug'));
        $row = DB::table('ra_storefront_requests')->where('reference', $ref)->first();
        $this->assertSame($this->s['a']['shop']->id, (int) $row->ra_shop_id);
        $this->assertSame(0, DB::table('ra_storefront_requests')->where('ra_shop_id', $this->s['b']['shop']->id)->count());
        $att = DB::table('ra_app_attributions')->where('reference', $ref)->first();
        $this->assertSame('window-qr', $att->link);
        $this->assertSame('buy', $att->kind);
        // Another seller's product id is never accepted, so sellers are never swapped.
        $this->order('a', $this->s['b']['products'][0], 1, 1400)->assertStatus(422);
        // The Alpha account is not signed in at Beta: accounts stay per seller.
        $this->order('b', $this->s['b']['products'][0], 1, 1400)->assertStatus(401);
        // A bad campaign code is refused.
        $this->order('a', $this->s['a']['products'][0], 1, 1500, 'Bad Code!')->assertStatus(422);
    }

    public function test_app_respects_the_same_stock_as_the_website_and_the_shops_item_choice(): void
    {
        $this->list('b');
        $acc = $this->account('b', 'sam@example.test');
        $this->withSession(['retail.account' => $acc]);
        $p = $this->s['b']['products'][0];
        // Two in stock: asking for three is refused.
        $this->order('b', $p, 3, 1400)->assertStatus(422);
        // The shop hides the item from the app only: the app no longer lists or sells it.
        $this->actingAs($this->s['b']['owner'])->post('/pos/customer-app/items', ['shown' => []])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->assertFalse((bool) DB::table('ra_products')->where('id', $p)->value('publish_app'));
        $this->assertTrue((bool) DB::table('ra_products')->where('id', $p)->value('publish_website'));
        $this->getJson('/api/v1/market/sellers/beta/catalogue')->assertOk()->assertJsonCount(0, 'items');
        $this->withSession(['retail.account' => $acc]);
        $this->order('b', $p, 1, 1400)->assertStatus(422);
    }

    public function test_owners_cannot_touch_other_shops_and_paused_sellers_disappear(): void
    {
        $this->list('a');
        $this->list('b');
        // Alpha's owner sends Beta's product id: it is ignored.
        $this->actingAs($this->s['a']['owner'])->post('/pos/customer-app/items', ['shown' => [$this->s['a']['products'][0], $this->s['b']['products'][0]]])->assertRedirect();
        $this->assertNull(DB::table('ra_products')->where('id', $this->s['b']['products'][0])->value('publish_app'));
        $this->assertTrue((bool) DB::table('ra_products')->where('id', $this->s['a']['products'][0])->value('publish_app'));
        $this->assertFalse((bool) DB::table('ra_products')->where('id', $this->s['a']['products'][1])->value('publish_app'));
        // Link names are unique across shops.
        $this->actingAs($this->s['a']['owner'])->post('/pos/customer-app', ['display_name' => 'Alpha', 'slug' => 'beta'])->assertSessionHasErrors('slug');
        // Staff other than the owner cannot manage the listing.
        $cashier = User::create(['name' => 'C', 'email' => 'c@example.test', 'password' => 'test-password-123456', 'ra_shop_id' => $this->s['a']['shop']->id, 'ra_role' => 'cashier', 'ra_status' => 'active']);
        $this->actingAs($cashier)->get('/pos/customer-app')->assertForbidden();
        // Pause Beta: it leaves discovery, its link and its API.
        $id = DB::table('ra_app_sellers')->where('slug', 'beta')->value('id');
        $this->actingAs($this->admin)->post("/admin/customer-app/$id", ['action' => 'pause', 'note' => 'Paused for review'])->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/market/sellers')->assertOk()->assertJsonCount(1, 'sellers');
        $this->getJson('/api/v1/market/sellers/beta/catalogue')->assertNotFound();
        $this->get('/s/beta')->assertNotFound();
        $hits = $this->getJson('/api/v1/market/search?q=charger')->json('results');
        $this->assertSame(['alpha'], collect($hits)->pluck('seller.slug')->unique()->values()->all());
        $this->actingAs($this->admin)->get('/admin/customer-app')->assertOk()->assertSee('Paused for review');
    }

    public function test_existing_single_shop_customer_app_is_unchanged_when_no_app_choice_is_made(): void
    {
        // publish_app stays null: website items keep showing in the app catalogue.
        $this->list('a');
        $this->getJson('/api/v1/market/sellers/alpha/catalogue')->assertOk()->assertJsonCount(2, 'items');
    }

    /** Q-CAP-3: one customer login across shops; each shop keeps only its own records; each checkout goes to one shop. */
    public function test_one_marketplace_sign_in_works_at_every_shop_and_shops_stay_private(): void
    {
        $this->list('a');
        $this->list('b');
        $this->getJson('/api/v1/market/account/session')->assertOk()->assertJsonPath('signed_in', false);
        $this->getJson('/api/v1/market/account/orders')->assertUnauthorized();
        // Sign in once with an emailed code (the challenge is seeded the way start() stores it).
        $this->postJson('/api/v1/market/account/code', ['email' => 'Sam@Example.test'])->assertOk()->assertJsonPath('sent', true);
        $challenge = session('market.challenge');
        $this->assertSame('sam@example.test', $challenge['email']);
        $id = $challenge['id'];
        $this->withSession(['market.challenge' => ['email' => 'sam@example.test', 'id' => $id, 'expires' => now()->addMinutes(5)->timestamp,
            'digest' => hash_hmac('sha256', $id.'12345678', (string) config('app.key'))]]);
        $this->postJson('/api/v1/market/account/verify', ['code' => '87654321'])->assertStatus(422);
        $this->postJson('/api/v1/market/account/verify', ['code' => '12345678'])->assertOk()->assertJsonPath('signed_in', true);
        $this->getJson('/api/v1/market/account/session')->assertJsonPath('signed_in', true)->assertJsonPath('email', 's••@example.test');

        // Browsing a shop while signed in creates nothing at that shop.
        $this->getJson('/api/v1/market/sellers/alpha/account/session')->assertOk()->assertJsonPath('signed_in', true);
        $this->getJson('/api/v1/market/sellers/beta/catalogue')->assertOk();
        $this->assertSame(0, DB::table('ra_storefront_accounts')->count());

        // The same sign-in checks out at Alpha and then at Beta; each order goes to its own shop.
        $refA = $this->order('a', $this->s['a']['products'][0], 1, 1500)->assertOk()->json('ref');
        $refB = $this->order('b', $this->s['b']['products'][0], 1, 1400)->assertOk()->json('ref');
        $this->assertSame($this->s['a']['shop']->id, (int) DB::table('ra_storefront_requests')->where('reference', $refA)->value('ra_shop_id'));
        $this->assertSame($this->s['b']['shop']->id, (int) DB::table('ra_storefront_requests')->where('reference', $refB)->value('ra_shop_id'));
        // Each shop now has its own customer record, created by the order, and nothing else.
        $this->assertSame(1, DB::table('ra_storefront_accounts')->where('ra_shop_id', $this->s['a']['shop']->id)->where('email', 'sam@example.test')->count());
        $this->assertSame(1, DB::table('ra_storefront_accounts')->where('ra_shop_id', $this->s['b']['shop']->id)->where('email', 'sam@example.test')->count());
        // A basket cannot mix sellers: Beta's item is refused at Alpha.
        $this->order('a', $this->s['b']['products'][0], 1, 1400)->assertStatus(422);
        // Inside a shop, the history shows only that shop's orders.
        $this->assertSame([$refA], collect($this->getJson('/api/v1/market/sellers/alpha/account/history')->assertOk()->json('requests'))->pluck('reference')->all());
        $this->assertSame([$refB], collect($this->getJson('/api/v1/market/sellers/beta/account/history')->assertOk()->json('requests'))->pluck('reference')->all());
        $this->getJson('/api/v1/market/sellers/alpha/requests/'.$refB)->assertNotFound();
        // The customer alone sees both, each with its seller.
        $orders = collect($this->getJson('/api/v1/market/account/orders')->assertOk()->json('orders'));
        $this->assertEqualsCanonicalizing([$refA => 'alpha', $refB => 'beta'], $orders->pluck('seller', 'reference')->all());
        // The owner of Alpha sees Alpha's request in the POS, never Beta's.
        $this->assertSame(0, DB::table('ra_storefront_requests')->where('ra_shop_id', $this->s['a']['shop']->id)->where('reference', $refB)->count());
        // A paused seller drops out of the customer's list but keeps its own records.
        DB::table('ra_app_sellers')->where('slug', 'beta')->update(['status' => 'paused']);
        $this->assertSame([$refA], collect($this->getJson('/api/v1/market/account/orders')->json('orders'))->pluck('reference')->all());
        // Signing out ends it everywhere.
        $this->postJson('/api/v1/market/account/logout')->assertOk();
        $this->order('a', $this->s['a']['products'][0], 1, 1500)->assertUnauthorized();
        $this->getJson('/api/v1/market/account/orders')->assertUnauthorized();
    }
}
