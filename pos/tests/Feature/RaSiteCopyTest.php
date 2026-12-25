<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Platform\RaWebhooks;
use App\Support\RaFrontendSites;
use App\Services\SiteCopy\{PageReader, SiteCopy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Http};
use Tests\TestCase;

/** Every shop, price and website here is made up. */
class RaSiteCopyTest extends TestCase
{
    use RefreshDatabase;

    private int $shop;
    private int $branch;
    private User $owner;
    private array $opened = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_site_copy.shops' => 'all']);
        [$this->shop, $this->branch, $this->owner] = $this->shop('one');
        RaWebhooks::$resolver = fn ($h) => str_contains($h, 'private') ? ['10.0.0.5'] : ['93.184.216.34'];
        $n = ['created_at' => now(), 'updated_at' => now()];
        foreach (['iPhone 12' => 7000, 'iPhone 13' => 8000, 'iPhone 14' => 74000, 'iPhone 14 Pro' => 12000, 'iPhone 15' => 11000] as $m => $p) {
            $id = DB::table('ra_catalog_devices')->insertGetId(['ra_shop_id' => $this->shop, 'brand' => 'Apple', 'model' => $m, 'device_type' => 'Phone', 'active' => 1] + $n);
            $this->repair($m, 'Screen', $p, $id);
        }
        $this->repair('iPhone 13', 'Battery', 4500);
        foreach ([['CASE-1', 'Clear Case iPhone 14', 999], ['CAB-1', 'USB-C Cable 1m', 599]] as [$sku, $name, $p]) DB::table('ra_products')->insert(['ra_shop_id' => $this->shop, 'sku' => $sku, 'name' => $name, 'price_pence' => $p, 'cost_pence' => 100, 'vat_bps' => 2000, 'is_active' => 1] + $n);
    }

    protected function tearDown(): void
    {
        RaWebhooks::$resolver = null;
        parent::tearDown();
    }

    private function shop(string $k): array
    {
        $n = ['created_at' => now(), 'updated_at' => now()];
        $s = DB::table('ra_shops')->insertGetId(['name' => "Shop $k", 'slug' => "shop-$k", 'contact_email' => "$k@example.test", 'status' => 'approved'] + $n);
        $b = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $s, 'name' => 'Main', 'address' => '1 New Road', 'city' => 'Leeds', 'postcode' => 'LS1 1AA', 'landline' => '01632 960001', 'is_active' => 1, 'latitude' => 53.8, 'longitude' => -1.5] + $n);
        DB::table('ra_frontend_sites')->insert(['host' => "testweb.shop-$k.example", 'slug' => RaFrontendSites::slug("testweb.shop-$k.example"), 'ra_shop_id' => $s, 'default_branch_id' => $b, 'secret' => Crypt::encryptString('synthetic-secret'), 'status' => 'active', 'storefront_enabled' => 1] + $n);
        return [$s, $b, User::query()->forceCreate(['name' => 'O', 'email' => "o$k@example.test", 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $s])];
    }

    private function repair(string $m, string $r, int $p, ?int $device = null): void
    {
        DB::table('ra_repair_services')->insert(['ra_shop_id' => $this->shop, 'device_brand' => 'Apple', 'device_model' => $m, 'repair_name' => $r, 'model_key' => mb_strtolower($m), 'repair_key' => mb_strtolower($r), 'price_pence' => $p, 'is_active' => 1, 'ask_quote' => 0, 'device_id' => $device, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function website(array $pages): void
    {
        Http::preventStrayRequests();
        Http::fake(function ($r) use ($pages) {
            $this->opened[] = $r->url(); $this->assertSame('GET', $r->method()); $this->assertSame('shop-one.example', parse_url($r->url(), PHP_URL_HOST));
            $k = parse_url($r->url(), PHP_URL_PATH).(($q = parse_url($r->url(), PHP_URL_QUERY)) ? "?$q" : ''); $b = $pages[$k] ?? null;
            return $b === null ? Http::response('no', 404) : Http::response($b, 200);
        });
    }

    private function plain(): void
    {
        $ld = json_encode(['@context' => 'https://schema.org', '@type' => 'MobilePhoneStore', 'name' => 'Shop one', 'telephone' => '01632 960999', 'address' => ['streetAddress' => '1 New Road', 'addressLocality' => 'Leeds', 'postalCode' => 'LS1 1AA'],
            'openingHoursSpecification' => [['dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'], 'opens' => '09:00', 'closes' => '17:30']]]);
        $case = json_encode(['@type' => 'Product', 'name' => 'Clear Case iPhone 14', 'sku' => 'CASE-1', 'offers' => ['@type' => 'Offer', 'price' => '12.99', 'priceCurrency' => 'GBP']]);
        $this->website(['/' => "<html><body><script type=\"application/ld+json\">$ld</script><p>We deliver with Royal Mail. Pay with PayPal.</p><a href=\"/repairs\">Repairs</a><a href=\"/cart\">Cart</a><a href=\"/my-account/logout\">x</a><a href=\"/shop?add-to-cart=5\">Add</a><a href=\"https://other.example/p\">o</a><a href=\"https://www.facebook.com/shopone\">f</a><a href=\"/case\">Case</a></body></html>",
            '/repairs' => '<h2>Prices</h2><table><tr><th>Model</th><th>Screen Repair</th><th>Battery</th></tr><tr><td>Apple iPhone 12</td><td>£70</td><td>£40</td></tr><tr><td>iPhone 13</td><td>£85.00</td><td>£45</td></tr><tr><td>iPhone 14</td><td>£100</td><td></td></tr><tr><td>iPhone 14 Pro</td><td>from £110</td><td></td></tr><tr><td>Nokia 3310</td><td>£30</td><td></td></tr></table>',
            '/case' => "<script type=\"application/ld+json\">$case</script>"]);
    }

    private function read(): object
    {
        $this->actingAs($this->owner)->post('/pos/website/old-website/read')->assertRedirect('/pos/website/old-website');
        for ($i = 0; $i < 5; $i++) if ($this->postJson('/pos/website/old-website/step')->assertOk()->json('status') !== 'reading') break;
        return SiteCopy::latest($this->shop);
    }

    private function compare(object $c): array { return SiteCopy::compare($this->shop, json_decode($c->state, true)['items']); }
    private function price(string $m, string $r = 'Screen'): int { return (int) DB::table('ra_repair_services')->where('ra_shop_id', $this->shop)->where('device_model', $m)->where('repair_name', $r)->value('price_pence'); }
    private function answer(array $a, ?string $mark = null) { return $this->actingAs($this->owner)->post('/pos/website/old-website/save', ['mark' => $mark ?? SiteCopy::mark($this->compare(SiteCopy::latest($this->shop))), 'answers' => json_encode($a)]); }

    public function test_it_shows_where_prices_differ_and_points_out_the_odd_one(): void
    {
        $this->plain(); $copy = $this->read(); $this->assertSame('read', $copy->status); $c = $this->compare($copy);
        $this->assertSame(2, $c['same']); // iPhone 12 screen £70, iPhone 13 battery £45
        $this->assertSame(['iPhone 14, Screen' => [10000, 74000], 'iPhone 13, Screen' => [8500, 8000], 'Clear Case iPhone 14' => [1299, 999]], collect($c['diff'])->mapWithKeys(fn ($r) => [$r->name => [$r->web, $r->pos]])->all());
        $this->assertStringContainsString('The POS price looks odd. You usually charge about £110', $c['diff'][0]->odd); $this->assertNull($c['diff'][1]->odd);
        $this->assertSame(['iPhone 12'], collect($c['only'])->where('kind', 'repair')->map(fn ($r) => str_contains($r->name, 'iPhone 12') ? 'iPhone 12' : $r->name)->values()->all());
        $this->assertSame(1, $c['unsure']); // a repair for a model the shop doesn't have is not turned into a product
        foreach ($this->opened as $u) $this->assertDoesNotMatchRegularExpression('/cart|account|other\.example/', $u);
        $this->get('/pos/website/old-website')->assertOk()->assertSee('Which prices do you want to keep?')->assertSee('£740')->assertSee('£640 less on the old website')->assertSee('01632 960999')->assertSee('Royal Mail')->assertSee('PayPal');
        $this->assertSame(74000, $this->price('iPhone 14')); $this->assertSame(0, DB::table('ra_branch_hours')->count()); // reading changes nothing
    }

    public function test_the_shopkeeper_chooses_and_can_undo(): void
    {
        $this->plain(); $c = $this->compare($this->read()); $new = $c['only'][0]->id; $odd = $c['diff'][0]->id;
        $this->answer(['all' => 'web'])->assertSessionHasErrors('answers'); $this->assertSame(8000, $this->price('iPhone 13')); // the odd price needs its own answer
        $this->answer(['all' => 'web', 'rows' => [$odd => 'web'], 'add' => [$new, 'new:made-up'], 'details' => ['phone', 'hours', 'social_facebook', 'nonsense']])->assertSessionHasNoErrors();
        $this->assertSame([10000, 8500, 7000, 4000], [$this->price('iPhone 14'), $this->price('iPhone 13'), $this->price('iPhone 12'), $this->price('iPhone 12', 'Battery')]);
        $p = DB::table('ra_products')->where('sku', 'CASE-1')->first(); $this->assertSame([999, 1299], [(int) $p->price_pence, (int) $p->website_price_pence]); // the till price stays
        $b = DB::table('ra_branches')->find($this->branch); $this->assertSame(['01632 960999', '1 New Road'], [$b->landline, $b->address]);
        $this->assertSame(7, DB::table('ra_branch_hours')->where('ra_branch_id', $this->branch)->count()); $this->assertSame('https://www.facebook.com/shopone', DB::table('ra_shop_social_links')->value('url'));
        $this->answer(['all' => 'web', 'rows' => [$odd => 'web']])->assertSessionHasErrors('answers'); // answered once only
        $this->get('/pos/website/old-website')->assertOk()->assertSee('Undo all of this');
        DB::table('ra_repair_services')->where('device_model', 'iPhone 13')->where('repair_name', 'Screen')->update(['price_pence' => 8800]);
        $this->post('/pos/website/old-website/undo')->assertSessionHasNoErrors();
        $this->assertSame([74000, 8800], [$this->price('iPhone 14'), $this->price('iPhone 13')]); // changed by hand since: left alone
        $this->assertNull(DB::table('ra_products')->where('sku', 'CASE-1')->value('website_price_pence')); $this->assertSame('01632 960001', DB::table('ra_branches')->find($this->branch)->landline);
        $this->assertSame(0, DB::table('ra_branch_hours')->count()); $this->assertSame(0, DB::table('ra_shop_social_links')->count());
        $this->assertSame(0, (int) DB::table('ra_repair_services')->where('device_model', 'iPhone 12')->where('repair_name', 'Battery')->value('is_active'));
    }

    public function test_keeping_pos_prices_changes_nothing_and_a_late_change_stops_the_save(): void
    {
        $this->plain(); $copy = $this->read(); $c = $this->compare($copy); $mark = SiteCopy::mark($c); $before = DB::table('ra_repair_services')->orderBy('id')->pluck('price_pence')->all();
        DB::table('ra_repair_services')->where('device_model', 'iPhone 13')->where('repair_name', 'Screen')->update(['price_pence' => 8100]);
        $this->answer(['all' => 'web', 'rows' => [$c['diff'][0]->id => 'web']], $mark)->assertSessionHasErrors('answers'); $this->assertSame(74000, $this->price('iPhone 14'));
        DB::table('ra_repair_services')->where('price_pence', 8100)->update(['price_pence' => 8000]);
        $this->assertTrue(SiteCopy::asks($this->shop));
        $this->answer(['all' => 'pos', 'rows' => [$c['diff'][0]->id => 'pos']])->assertSessionHasNoErrors();
        $this->assertSame($before, DB::table('ra_repair_services')->orderBy('id')->pluck('price_pence')->all()); $this->assertFalse(SiteCopy::asks($this->shop));
    }

    public function test_shop_software_lists_are_read_with_their_choices(): void
    {
        $gbp = fn ($p, $x = []) => ['prices' => ['price' => (string) $p, 'currency_code' => 'GBP', 'currency_minor_unit' => 2] + $x];
        $woo = PageReader::woo([['name' => 'USB-C Cable 1m', 'sku' => 'CAB-1', 'type' => 'simple'] + $gbp(599), ['name' => 'Case', 'type' => 'variable'] + $gbp(500, ['price_range' => ['min_amount' => '500']]), ['name' => 'Case', 'type' => 'variation', 'variation' => 'Colour: Red'] + $gbp(700), ['name' => 'Euro', 'type' => 'simple', 'prices' => ['price' => '100', 'currency_code' => 'EUR']]]);
        $this->assertSame([['USB-C Cable 1m', 599], ['Case Red', 700]], array_map(fn ($i) => [$i['name'], $i['price']], $woo));
        $this->assertSame([['Phone 64GB', 12000]], array_map(fn ($i) => [$i['name'], $i['price']], PageReader::shopify([['title' => 'Phone', 'variants' => [['title' => '64GB', 'price' => '120.00']]]])));
        $this->assertSame(SiteCopy::key('Apple iPhone 14 Screen Replacement'), SiteCopy::key('Display repair - iPhone 14')); $this->assertNotSame(SiteCopy::key('iPhone 14 Screen'), SiteCopy::key('iPhone 14 Pro Screen')); $this->assertNotSame(SiteCopy::key('S21 Screen'), SiteCopy::key('S21+ Screen'));
    }

    public function test_only_the_owner_only_its_own_address_and_only_when_switched_on(): void
    {
        $this->plain(); $this->read(); [, , $two] = $this->shop('two');
        $this->actingAs($two)->get('/pos/website/old-website')->assertOk()->assertSee('shop-two.example')->assertDontSee('£740'); $this->postJson('/pos/website/old-website/step')->assertNotFound();
        $m = User::query()->forceCreate(['name' => 'M', 'email' => 'm@example.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($m)->get('/pos/website/old-website')->assertForbidden(); $this->post('/pos/website/old-website/read')->assertForbidden();
        // An address that points inside a private network is never opened.
        RaWebhooks::$resolver = fn () => ['10.0.0.5']; $this->opened = []; $this->assertSame('failed', $this->read()->status); $this->assertSame([], $this->opened);
        $this->get('/pos/website/old-website')->assertOk()->assertSee("We couldn't read it"); $this->post('/pos/website/old-website/skip')->assertRedirect(); $this->assertFalse(SiteCopy::asks($this->shop));
        // Once the main domain shows a POS theme there is no old website to read.
        DB::table('ra_frontend_sites')->insert(['host' => 'shop-one.example', 'slug' => RaFrontendSites::slug('shop-one.example'), 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch, 'secret' => Crypt::encryptString('synthetic-secret'), 'status' => 'active', 'storefront_enabled' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertNull(SiteCopy::host($this->shop)); $this->post('/pos/website/old-website/read')->assertStatus(422);
        config(['ra_site_copy.shops' => '0']); $this->get('/pos/website/old-website')->assertNotFound(); $this->assertFalse(SiteCopy::on($this->shop));
    }

    public function test_the_same_model_spelled_two_ways_matches_and_different_models_never_do(): void
    {
        foreach ([['Galaxy A 55 Screen', 'Samsung Galaxy A55 5G Screen Replacement'], ['Galaxy A50 S Battery', 'Galaxy A50s Battery'], ['Apple iphone13 mini Battery', 'iPhone 13 mini Battery Replacement'], ['iPad 10 TH GEN (2022) Screen', 'iPad 10TH Gen (2022) Screen'], ['Galaxy Flip 4 Outer Screen', 'Galaxy Z Flip 4 Outer Screen'], ['iPhone 14 Charging Doc Replacement', 'iPhone 14 Charging Port Repair']] as [$a, $b]) $this->assertSame(SiteCopy::key($a), SiteCopy::key($b));
        foreach ([['Galaxy A50 Screen', 'Galaxy A50 S Screen'], ['Galaxy Flip 4 Screen', 'Galaxy Z Fold 4 Screen'], ['Galaxy Tab A 10 Screen', 'Galaxy A10 Screen'], ['iPhone 13 Screen', 'iPhone 13 mini Screen'], ['Galaxy S22 Screen', 'Galaxy S22 Plus Screen']] as [$a, $b]) $this->assertNotSame(SiteCopy::key($a), SiteCopy::key($b));
    }

    public function test_price_cards_are_read_only_where_the_page_names_the_device(): void
    {
        $step = fn ($l, $v) => "<div class=\"pl-step is-done\"><div class=\"pl-step__label\">$l</div><div class=\"pl-step__meta\">$v</div></div>";
        $card = fn ($t, $p, $x = '') => "<a class=\"repair-card\" href=\"/x?price=1\"><h3>$t</h3><div>$x<span>£$p</span><br><div>3x £9.99</div></div></a>";
        $pages = ['/' => '<a href="/buy">b</a>', '/buy' => '<div><h4>Choose Your Device</h4><p>MAX PRICE:</p><span>£12,000</span></div>'];
        foreach (['iPhone 12' => '39.00', 'iPhone 13' => '35.00', 'iPhone 14' => '39.00', 'iPhone 14 Pro' => '39.00', 'iPhone 15' => '339.00'] as $m => $p) {
            $u = '/repair/'.str_replace(' ', '-', strtolower($m)); $pages['/'] .= "<a href=\"$u\">$m</a>";
            $pages[$u] = $step('Device Type', 'Repair My Phone').$step('Brand', 'Apple').$step('Model', $m).'<div class="grid">'.$card('Mobile Screen Repair', '80.00', '<del>£95.00</del>').$card('Charging Port', $p).'<div><h3>Two prices</h3><i>£5</i><i>£6</i></div></div>';
        }
        $this->website($pages); $s = json_decode($this->read()->state, true); $names = array_column($s['items'], 'price', 'name');
        $this->assertCount(10, $names); $this->assertSame([8000, 33900], [$names['Apple iPhone 14 Mobile Screen Repair'], $names['Apple iPhone 15 Charging Port']]);
        $c = SiteCopy::compare($this->shop, $s['items']); $this->assertSame(1, $c['same']); $this->assertCount(4, $c['diff']); $this->assertCount(5, $c['only']);
        $odd = array_values(array_filter($c['only'], fn ($r) => $r->odd)); $this->assertCount(1, $odd); $this->assertSame([33900, 'This looks odd. Your old website usually charges about £39 for this.'], [$odd[0]->web, $odd[0]->odd]);
        $this->get('/pos/website/old-website')->assertOk()->assertSee('Your old website usually charges about £39 for this.');
    }
}
