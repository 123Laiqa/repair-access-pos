<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\{RaStripePaymentService, RaTestSamples, RaTradeConditions, StorefrontCatalogue};
use App\Support\{RaFrontendSites, StorefrontTenant};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http, Mail, Schema};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// Sample stock on the shops' test websites (owner, 31 Dec 2026). Synthetic shops only.
final class RaTestSamplesTest extends TestCase
{
    use RefreshDatabase;

    private const TEST = 'testweb.sample-shop.example';
    private const MAIN = 'sample-shop.example';
    private const OTHER = 'testweb.other-shop.example';
    private const SECRET = 'synthetic-samples';
    private const LINE = 'Items marked “Sample” are for testing only.';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $now = ['created_at' => now(), 'updated_at' => now()];
        foreach ([[190, 290], [191, 291]] as [$shop, $branch]) {
            DB::table('ra_shops')->insert(['id' => $shop, 'name' => 'Fixture '.$shop, 'slug' => 'fixture-'.$shop, 'contact_email' => 's'.$shop.'@example.test', 'status' => 'approved'] + $now);
            DB::table('ra_branches')->insert(['id' => $branch, 'ra_shop_id' => $shop, 'name' => 'Main '.$shop, 'is_active' => true] + $now);
        }
        DB::table('ra_branches')->insert(['id' => 292, 'ra_shop_id' => 190, 'name' => 'Second', 'is_active' => true] + $now);
        foreach ([self::TEST => [190, 290], self::MAIN => [190, 290], self::OTHER => [191, 291]] as $host => [$shop, $branch]) $this->site($host, $shop, $branch);
        config(['ra_test_samples.shops' => '190']);
    }

    protected function tearDown(): void { StorefrontTenant::reset(); parent::tearDown(); }

    private function site(string $host, int $shop, int $branch): void
    {
        DB::table('ra_frontend_sites')->insert(['host' => $host, 'slug' => str_replace('.', '-', $host), 'ra_shop_id' => $shop, 'default_branch_id' => $branch, 'secret' => Crypt::encryptString(self::SECRET),
            'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false, 'created_at' => now(), 'updated_at' => now()]);
        RaFrontendSites::forgetInstalled();
    }

    private function visit(string $host, string $uri = '/', array $body = []): TestResponse
    {
        StorefrontTenant::reset(); $this->flushHeaders();
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $body ? 'POST' : 'GET', $uri, '203.0.113.9'), self::SECRET);
        $this->withHeaders(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Origin' => 'https://'.$host]);
        $url = 'https://pos-origin.phonelabsburnley.co.uk'.$uri;
        return $body ? $this->postJson($url, $body) : $this->get($url);
    }

    private function items(string $host = self::TEST): array { return $this->visit($host, '/shop-catalogue.php')->assertOk()->json('items'); }

    /** Channels that show samples, and channels that show the shop's own things. */
    private function shows(string $host = self::TEST): array
    {
        $in = ['sample' => [], 'own' => []];
        foreach ($this->items($host) as $i) $in[str_starts_with($i['id'], 'sample-') ? 'sample' : 'own'][$i['channel']] = 1;
        return array_map(fn ($c) => collect($c)->keys()->sort()->values()->all(), $in);
    }

    private function buy(array $over = [], string $host = self::TEST): TestResponse
    {
        return $this->visit($host, '/shop-request.php', $over + ['key' => (string) Str::uuid(), 'type' => 'buy', 'method' => 'store', 'name' => 'Sam Sample', 'email' => 'Sam@example.test', 'phone' => '07000000000',
            'terms' => true, 'items' => [['id' => 'sample-buy-1', 'qty' => 1, 'price' => 14900], ['id' => 'sample-accessory-1', 'qty' => 2, 'price' => 999]], 'total' => 16898]);
    }

    private function sell(array $over = []): TestResponse
    {
        $s = collect($this->items())->firstWhere('id', 'sample-sell-1');
        return $this->visit(self::TEST, '/shop-request.php', $over + ['key' => (string) Str::uuid(), 'type' => 'sell', 'method' => 'store', 'name' => 'Sam Sample', 'email' => 'sam@example.test', 'phone' => '07000000000',
            'terms' => true, 'ownership' => true, 'payout' => 'cash', 'visit' => 'walk-in', 'branch' => 292, 'model' => $s['id'], 'condition_id' => $s['conditionId'], 'offer_version' => $s['offerVersion'], 'total' => 9000]);
    }

    private function refused(TestResponse $r, string $words): void
    {
        $r->assertStatus(422); $this->assertStringContainsString($words, $r->json('error'));
        $this->assertSame(0, DB::table(RaTestSamples::TABLE)->count());
        $this->assertSame(0, DB::table('ra_storefront_requests')->count());
    }

    /** One real thing in a section, the way the shop's own POS stores it. */
    private function own(string $channel, int $quantity = 3): int
    {
        $now = ['ra_shop_id' => 190, 'created_at' => now(), 'updated_at' => now()];
        $type = DB::table('ra_device_types')->insertGetId(['name' => 'Phone '.$channel] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId(['device_type_id' => $type, 'name' => 'Example'] + $now);
        $model = DB::table('ra_catalog_devices')->insertGetId(['device_type_id' => $type, 'device_brand_id' => $brand, 'device_type' => 'Phone', 'brand' => 'Example', 'model' => 'Real '.$channel, 'active' => 1] + $now);
        if ($channel === 'sell') {
            $c = app(RaTradeConditions::class);
            $good = $c->save(190, $this->user('owner')->id, ['name' => 'Good', 'bullets' => 'Works fully', 'scope_mode' => 'global', 'scopes' => []]);
            return DB::table('ra_sell_valuations')->insertGetId(['device_id' => $model, 'storage_gb' => 128, 'offer_pence' => 9000, 'publish_website' => true, 'active' => 1]
                + $c->valuationFields(190, $model, $good, ['storage_gb' => 128, 'memory_gb' => null, 'colour' => '']) + $now);
        }
        $id = DB::table('ra_products')->insertGetId(['sku' => $channel, 'name' => 'Real '.$channel, 'price_pence' => 5000, 'cost_pence' => 100, 'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['name' => 'Real '.$channel, 'channel' => $channel, 'active' => true] + $now);
        DB::table('ra_catalog_product_details')->insert(['product_id' => $id, 'category_id' => $cat, 'channel' => $channel, 'device_id' => $channel === 'buy' ? $model : null] + $now);
        DB::table('ra_stocks')->insert(['ra_branch_id' => 290, 'ra_product_id' => $id, 'quantity' => $quantity] + $now);
        return $id;
    }

    private function user(string $role, int $shop = 190, ?int $branch = null): User
    {
        $u = User::query()->forceCreate(['name' => $role, 'email' => Str::random(8).'@example.test', 'password' => bcrypt('x'), 'ra_role' => $role, 'ra_status' => 'active', 'ra_shop_id' => $shop]);
        if ($branch) DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'user_id' => $u->id, 'ra_branch_id' => $branch, 'created_at' => now(), 'updated_at' => now()]);
        return $u;
    }

    /** Every table except the sample orders (and the website row, which notes each visit): the whole database, so nothing that reads it can count a sample. */
    private function database(): array
    {
        $out = [];
        foreach (Schema::getTableListing(schemaQualified: false) as $t) if (!in_array($t, [RaTestSamples::TABLE, 'ra_frontend_sites', 'sessions', 'cache', 'cache_locks'], true)) $out[$t] = md5(json_encode(DB::table($t)->get()));
        return $out;
    }

    public function test_the_test_website_shows_labelled_samples_in_every_empty_section(): void
    {
        $this->assertSame(['sample' => ['accessories', 'buy', 'sell'], 'own' => []], $this->shows());
        foreach ($this->items() as $i) {
            $this->assertTrue($i['sample']);
            $this->assertStringStartsWith('Sample ', $i['name']);
            $this->assertGreaterThan(0, $i['price']);
            if ($i['channel'] !== 'sell') $this->assertSame(['290' => 5, '292' => 5], $i['branchStock']);
        }
        // Ten different things in each section (owner, 31 Dec 2026).
        $names = collect($this->items())->groupBy('channel')->map(fn ($c) => $c->pluck('name')->unique()->count())->sortKeys()->all();
        $this->assertSame(['accessories' => 10, 'buy' => 10, 'sell' => 10], $names);
        $this->assertCount(count($this->items()), collect($this->items())->pluck('id')->unique());
        $this->visit(self::TEST)->assertOk()->assertSee(self::LINE, false)->assertSee('Sample · for testing only', false);
    }

    public function test_the_main_website_never_shows_or_takes_a_sample(): void
    {
        foreach (['190', 'all'] as $on) {
            config(['ra_test_samples.shops' => $on]);
            $this->assertSame([], $this->items(self::MAIN));
            $this->visit(self::MAIN)->assertOk()->assertDontSee('Sample · for testing only', false)->assertDontSee('ra-sample-note', false);
            $this->refused($this->buy([], self::MAIN), 'only be ordered on the test website');
        }
        // The app, the marketplaces, the search pages and the POS read this list, not the test website's answer.
        $this->visit(self::TEST, '/shop-catalogue.php')->assertOk();
        StorefrontTenant::use(190, 290, self::TEST);
        $this->assertSame([], StorefrontCatalogue::items(true));
        StorefrontTenant::reset();
        foreach (['/sitemap.xml', '/robots.txt'] as $page) $this->assertStringNotContainsStringIgnoringCase('sample-buy', $this->visit(self::TEST, $page)->getContent());
    }

    public function test_going_live_leaves_the_samples_behind_on_the_test_address(): void
    {
        DB::table('ra_frontend_sites')->where('host', self::MAIN)->delete(); RaFrontendSites::forgetInstalled();
        $order = $this->buy()->assertOk()->json('ref');
        // "Go live" gives the main domain its own row; the test address keeps its own.
        $this->site(self::MAIN, 190, 290); $this->site('www.'.self::MAIN, 190, 290);
        foreach ([self::MAIN, 'www.'.self::MAIN] as $live) {
            $this->assertSame(['sample' => [], 'own' => []], $this->shows($live));
            $this->visit($live)->assertOk()->assertDontSee('ra-sample-note', false);
            $this->visit($live, '/shop-request.php', ['action' => 'status', 'ref' => $order, 'email' => 'sam@example.test'])->assertStatus(404);
        }
        $this->own('buy');
        $this->assertSame(['sample' => [], 'own' => ['buy']], $this->shows(self::MAIN));
        $this->assertSame(['sample' => ['accessories', 'sell'], 'own' => ['buy']], $this->shows());
        // Putting the main domain on the test address's own row instead ends the samples too.
        DB::table('ra_frontend_sites')->where('host', self::TEST)->update(['host' => 'shop.sample-shop.example']); RaFrontendSites::forgetInstalled();
        $this->assertSame([], $this->shows('shop.sample-shop.example')['sample']);
    }

    public function test_a_section_with_the_shops_own_stock_has_no_samples(): void
    {
        $left = ['accessories', 'buy', 'sell'];
        foreach (['buy', 'accessories', 'sell'] as $channel) {
            $id = $this->own($channel);
            $left = array_values(array_diff($left, [$channel]));
            $this->assertSame($left, $this->shows()['sample']);
            $ids[$channel] = $id;
        }
        $this->assertSame(['accessories', 'buy', 'sell'], $this->shows()['own']);
        // A sample still open in someone's browser is refused once real stock is in.
        $this->refused($this->buy(), 'the shop has its own stock now');
        // Sold out is not live stock; the shop's own sold-out listing stays as it is.
        DB::table('ra_stocks')->where('ra_product_id', $ids['buy'])->update(['quantity' => 0]);
        $this->assertSame(['sample' => ['buy'], 'own' => ['accessories', 'buy', 'sell']], $this->shows());
        // Price on request is.
        DB::table('ra_stocks')->where('ra_product_id', $ids['buy'])->update(['quantity' => 1]);
        DB::table('ra_products')->where('id', $ids['buy'])->update(['ask_quote' => true]);
        $this->assertSame([], $this->shows()['sample']);
    }

    public function test_only_named_shops_have_samples_and_the_answer_is_otherwise_the_same(): void
    {
        $this->own('buy');
        $this->assertSame([], $this->items(self::OTHER));
        config(['ra_test_samples.shops' => '']); $off = $this->visit(self::TEST, '/shop-catalogue.php')->getContent();
        foreach (['0', '19', '1900', '191'] as $no) {
            config(['ra_test_samples.shops' => $no]);
            $this->assertSame($off, $this->visit(self::TEST, '/shop-catalogue.php')->getContent());
            $this->visit(self::TEST)->assertDontSee('ra-sample-note', false);
        }
        config(['ra_test_samples.shops' => '190']); $on = $this->visit(self::TEST, '/shop-catalogue.php')->json(); $was = json_decode($off, true);
        $this->assertSame($was['items'], array_values(array_filter($on['items'], fn ($i) => empty($i['sample']))));
        unset($on['items'], $was['items']); $this->assertSame($was, $on);
        // Before the table exists, and on a switched-off or preview website, nothing changes.
        DB::table('ra_frontend_sites')->where('host', self::TEST)->update(['preview_only' => true]); RaFrontendSites::forgetInstalled();
        $this->visit(self::TEST)->assertDontSee('ra-sample-note', false);
        DB::table('ra_frontend_sites')->where('host', self::TEST)->update(['preview_only' => false]); RaFrontendSites::forgetInstalled();
        Schema::drop(RaTestSamples::TABLE);
        $this->assertSame($off, $this->visit(self::TEST, '/shop-catalogue.php')->getContent());
    }

    public function test_a_design_that_cannot_show_the_label_gets_no_samples(): void
    {
        config(['ra_storefront_themes.enabled' => true, 'ra_storefront_themes.publish_enabled' => true]);
        $this->assertCount(3, $this->shows()['sample']);
        DB::table('ra_shop_themes')->insert(['ra_shop_id' => 190, 'published_theme' => 'phonelabs-v3', 'published_version' => '1.0.0', 'created_at' => now(), 'updated_at' => now()]);
        $this->visit(self::TEST)->assertOk()->assertSee('Real people.', false)->assertDontSee('ra-sample-note', false);
        $this->assertSame([], $this->items());
        $this->refused($this->buy(), 'only be ordered on the test website');
    }

    public function test_a_sample_order_changes_nothing_the_shop_counts(): void
    {
        foreach (['buy', 'accessories'] as $c) $this->own($c, 0);
        $before = $this->database();
        $this->visit(self::TEST)->assertOk(); $this->items();
        $this->buy()->assertOk(); $this->sell()->assertOk();
        $this->assertSame($before, $this->database());
        $this->assertSame(2, DB::table(RaTestSamples::TABLE)->count());
        Mail::assertNothingSent(); Mail::assertNothingQueued();
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_a_sample_goes_through_the_whole_journey_and_a_retry_is_the_same_order(): void
    {
        $key = (string) Str::uuid();
        $r = $this->buy(['key' => $key])->assertOk()->assertJson(['type' => 'buy', 'total' => 16898, 'status' => 'test', 'email' => 'disabled', 'sample' => true, 'branch' => 'Main 190']);
        foreach (['payUrl', 'payElements', 'paymentRequired'] as $pay) $r->assertJsonMissingPath($pay);
        $this->assertMatchesRegularExpression('/^TEST-[0-9A-F]{12}$/', $r->json('ref'));
        $this->assertSame($r->json('ref'), $this->buy(['key' => $key])->assertOk()->json('ref'));
        $this->buy(['key' => $key, 'name' => 'Someone Else'])->assertStatus(422);
        $this->assertSame(1, DB::table(RaTestSamples::TABLE)->count());
        $ask = fn ($email, $host = self::TEST) => $this->visit($host, '/shop-request.php', ['action' => 'status', 'ref' => $r->json('ref'), 'email' => $email]);
        $this->assertStringContainsString('Test order received', $ask('SAM@example.test')->assertOk()->json('status'));
        $ask('other@example.test')->assertStatus(404);
        config(['ra_test_samples.shops' => 'all']); $ask('sam@example.test', self::OTHER)->assertStatus(404);
        $this->sell()->assertOk()->assertJson(['type' => 'sell', 'total' => 9000, 'status' => 'test', 'branch' => 'Second']);
    }

    public function test_a_sample_never_takes_money_even_where_online_payments_are_live(): void
    {
        config(['ra_stripe.mode' => 'live', 'ra_stripe.checkout_enabled' => true, 'ra_financial.actions_enabled' => true, 'ra_stripe.website_checkout' => true]);
        $now = ['ra_shop_id' => 190, 'created_at' => now(), 'updated_at' => now()];
        foreach (['card', 'klarna', 'pay_at_store'] as $m) {
            DB::table('ra_payment_method_settings')->insert(['mode' => 'live', 'method' => $m, 'enabled' => 1] + $now);
            DB::table('ra_workflow_payment_methods')->insert(['workflow' => 'buy', 'method' => $m, 'allowed' => 1] + $now);
        }
        $this->partialMock(RaStripePaymentService::class, fn ($m) => $m->shouldNotReceive('clientForShop'));
        $real = $this->own('accessories');
        $phone = [['id' => 'sample-buy-1', 'qty' => 1, 'price' => 14900]];
        foreach ([['retail_payment' => 'online'], ['retail_payment' => 'klarna'], ['retail_payment' => ['online']], ['method' => 'delivery'], ['method' => 'collect']] as $pay)
            $this->refused($this->buy($pay + ['items' => $phone, 'total' => 14900]), 'Pay at Store only');
        $mixed = [...$phone, ['id' => 'stock-'.$real, 'qty' => 1, 'price' => 5000]];
        $this->refused($this->buy(['items' => $mixed, 'total' => 19900]), 'cannot be ordered together');
        $this->refused($this->buy(['items' => array_reverse($mixed), 'total' => 19900]), 'cannot be ordered together');
        $this->refused($this->buy(['type' => 'exchange', 'items' => $phone]), 'cannot be part of an exchange');
        $this->refused($this->buy(['action' => 'exchange_pay', 'type' => null, 'items' => $phone]), 'cannot be part of an exchange');
        $this->assertSame(3, (int) DB::table('ra_stocks')->where('ra_product_id', $real)->value('quantity'));
        $this->buy(['items' => $phone, 'total' => 14900, 'retail_payment' => 'pay_at_store', 'inline_elements' => true])->assertOk()->assertJsonMissingPath('payUrl')->assertJsonMissingPath('payElements');
    }

    public function test_changed_prices_and_wrong_details_are_refused(): void
    {
        $one = fn ($line) => ['items' => [$line + ['id' => 'sample-buy-1', 'qty' => 1, 'price' => 14900]], 'total' => 14900];
        $this->refused($this->buy($one(['price' => 1])), 'price has changed');
        $this->refused($this->buy(['total' => 1]), 'total has changed');
        $this->refused($this->buy($one(['id' => 'sample-buy-99'])), 'no longer shown');
        $this->refused($this->buy($one(['id' => 'sample-sell-1', 'price' => 9000])), 'no longer shown');
        $this->refused($this->buy(['branch' => 291]), 'active branch');
        foreach ([['email' => 'no'], ['terms' => false], ['phone' => 'x'], ['key' => 'x'], $one(['qty' => 6]), ['items' => 'sample-buy-1', 'model' => 'sample-buy-1']] as $bad) $this->assertSame(422, $this->buy($bad)->getStatusCode());
        $this->refused($this->sell(['offer_version' => str_repeat('0', 64)]), 'condition again');
        $this->refused($this->sell(['condition_id' => 1]), 'condition again');
        $this->refused($this->sell(['ownership' => false]), 'ownership');
    }

    public function test_only_so_many_test_orders_an_hour(): void
    {
        for ($i = 0; $i < 60; $i++) $rows[] = ['ra_shop_id' => 190, 'ra_branch_id' => 290, 'request_key' => (string) Str::uuid(), 'fingerprint' => str_repeat('a', 64), 'reference' => 'TEST-'.$i, 'kind' => 'buy',
            'customer_name' => 'S', 'customer_email' => 's@example.test', 'customer_phone' => '0', 'details' => '{}', 'total_pence' => 1, 'created_at' => now(), 'updated_at' => now()];
        DB::table(RaTestSamples::TABLE)->insert($rows);
        $this->buy()->assertStatus(422);
        $this->assertSame(60, DB::table(RaTestSamples::TABLE)->count());
    }

    public function test_the_pos_marks_them_as_tests_for_the_right_people_only(): void
    {
        $buy = $this->buy()->json('ref'); $sell = $this->sell()->json('ref');
        StorefrontTenant::reset(); $this->flushHeaders(); $this->app['url']->forceRootUrl(config('app.url'));
        $see = fn (User $u) => $this->actingAs($u)->get(route('ra.storefront.inbox'))->assertOk();
        $see($this->user('owner'))->assertSee('Test orders')->assertSee($buy)->assertSee($sell)->assertSee('Nothing to do')->assertDontSee('Complete collection');
        $see($this->user('manager', 190, 290))->assertSee($buy)->assertDontSee($sell);
        $see($this->user('cashier', 190, 292))->assertDontSee('Test orders');
        $see($this->user('owner', 191))->assertDontSee('Test orders');
    }

    public function test_test_orders_are_deleted_after_thirty_days(): void
    {
        $old = $this->buy()->json('ref'); $new = $this->buy()->json('ref');
        DB::table(RaTestSamples::TABLE)->where('reference', $old)->update(['created_at' => now()->subDays(31)]);
        config(['ra_test_samples.shops' => '']);
        $this->artisan('ra:sample-orders-tidy')->expectsOutput('Sample orders deleted: 1')->assertSuccessful();
        $this->assertSame([$new], DB::table(RaTestSamples::TABLE)->pluck('reference')->all());
    }

    public function test_the_migration_goes_down_and_up(): void
    {
        $m = require database_path('migrations/2026_12_31_210000_create_ra_sample_orders.php');
        $m->up(); $m->down(); $this->assertFalse(Schema::hasTable(RaTestSamples::TABLE));
        $m->up(); $this->assertTrue(Schema::hasTable(RaTestSamples::TABLE));
    }
}
