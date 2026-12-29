<?php

namespace Tests\Feature;

use App\Models\{RaBranch, RaShop, User};
use App\Services\Hosting\{RaHostingDriver, RaNetProbe};
use App\Services\Phones\{Accounts, PhoneStock};
use App\Services\TradeSite\{Buyers, GoLive, Orders, TradeSite};
use App\Support\{RaFrontendSites, TestCopy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Http, Mail};
use Illuminate\Support\Str;
use Tests\Support\{FakeCpanel, FakeNetProbe};
use Tests\TestCase;

/** A shop's trade website: who sees prices, orders into the POS, the owner's settings and Go live. Made-up shops, people and prices. */
class RaTradeSiteTest extends TestCase
{
    use RefreshDatabase;

    private const WEB = 'testweb.shop-one.example';
    private const LIVE = 'shop-one.example';
    private const PW = 'a-long-password-1';

    private User $webOwner; private User $owner; private User $rival; private RaBranch $branch; private int $web; private int $shop; private object $site; private FakeCpanel $cp; private FakeNetProbe $net;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        [$this->webOwner, $wb] = $this->shop('one');
        [$this->owner, $this->branch] = $this->shop('stock');
        [$this->rival] = $this->shop('two');
        [$this->web, $this->shop] = [(int) $this->webOwner->ra_shop_id, (int) $this->owner->ra_shop_id];
        @mkdir($dir = sys_get_temp_dir().'/ra-trade-site-sessions-'.getmypid());
        config(['session.driver' => 'file', 'session.files' => $dir, 'ra_trade_site.enabled' => true, 'ra_phone_trade.shops' => 'all', 'ra_financial.actions_enabled' => true]);
        foreach ([[self::WEB, $this->web, 1, $wb], ['pos.stock.example', $this->shop, 0, $this->branch]] as [$h, $s, $w, $b]) DB::table('ra_frontend_sites')->insert(['host' => $h, 'slug' => RaFrontendSites::slug($h), 'ra_shop_id' => $s, 'default_branch_id' => $b->id, 'secret' => Crypt::encryptString('synthetic-secret'), 'status' => 'active', 'storefront_enabled' => $w, 'preview_only' => $w, 'created_at' => now(), 'updated_at' => now()]);
        RaFrontendSites::forgetInstalled();
        DB::table('ra_trade_sites')->insert(['web_shop_id' => $this->web, 'stock_shop_id' => $this->shop, 'ra_branch_id' => $this->branch->id, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->site = TradeSite::forWeb($this->web);
        $this->cp = new FakeCpanel();
        $this->cp->account('shopone', '', [self::LIVE => 'main']);
        $this->cp->subs['shopone'] = [self::WEB => '/home/shopone/'.self::WEB];
        $this->cp->files['/home/shopone/public_html'] = ['index.html' => 'OLD HOME', '.htaccess' => 'old rules'];
        $this->app->instance(RaHostingDriver::class, $this->cp);
        $this->app->instance(RaNetProbe::class, $this->net = new FakeNetProbe());
        $this->stock(1, 3);
    }

    private function shop(string $n): array
    {
        $s = RaShop::create(['name' => "Trade $n", 'slug' => "ts-$n", 'contact_email' => "ts-$n@example.test", 'status' => 'approved']);
        return [User::forceCreate(['name' => "Person $n", 'email' => "person-$n@example.test", 'password' => bcrypt('x'), 'ra_shop_id' => $s->id, 'ra_role' => 'owner', 'ra_status' => 'active']), RaBranch::create(['ra_shop_id' => $s->id, 'name' => "Main $n", 'address' => '1 Test Road', 'city' => 'Testtown', 'postcode' => 'TE1 1ST'])];
    }

    private function imei(int $n): string
    {
        $b = '35000000'.str_pad((string) $n, 6, '0', STR_PAD_LEFT); $t = 0;
        foreach (str_split($b) as $i => $c) { $x = (int) $c * ($i % 2 ? 2 : 1); $t += $x > 9 ? $x - 9 : $x; }
        return $b.((10 - $t % 10) % 10);
    }

    private function stock(int $from, int $n, string $model = '13 PRO MAX', string $sale = '431.17', string $grade = 'A'): void
    {
        PhoneStock::save($this->shop, (int) $this->branch->id, (int) $this->owner->id, array_map(fn ($i) => ['type' => 'Phone', 'make' => 'APPLE', 'model' => $model, 'capacity' => '128', 'grade' => $grade, 'colour' => 'SIERRA BLUE', 'imei' => $this->imei($i), 'purchase' => '333.33', 'sale' => $sale], range($from, $from + $n - 1)),
            ['new_supplier' => 'North Supply', 'reference' => 'D'.$from, 'received_on' => now()->toDateString(), 'request_key' => (string) Str::uuid()]);
    }

    private function ask(string $method, string $uri, array $body = [], string $host = self::WEB)
    {
        $ts = (string) time();
        $this->flushHeaders();
        app('auth')->forgetGuards();
        $this->app->forgetScopedInstances();
        app('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $method, $uri, '203.0.113.9'), 'synthetic-secret');
        return $this->call($method, 'https://pos-origin.phonelabsburnley.co.uk'.$uri, $body, $this->jar, [], $this->transformHeadersToServerVars(['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Accept' => $method === 'GET' ? 'text/html' : 'application/json']));
    }

    private array $jar = [];

    private function staff(User $u): static
    {
        $this->flushHeaders();
        $this->app->forgetScopedInstances();
        app('session')->forgetDrivers();
        $this->app->forgetInstance('session.store');
        app('url')->setRequest(\Illuminate\Http\Request::create('http://localhost'));
        return $this->actingAs($u);
    }

    private function go(string $method, string $uri, array $body = [], string $host = self::WEB)
    {
        $r = $this->ask($method, $uri, $body, $host);
        foreach ($r->baseResponse->headers->getCookies() as $c) $this->jar[$c->getName()] = $c->getValue();
        return $r;
    }

    private function state(): array
    {
        return $this->go('GET', '/trade/state')->assertOk()->json('state');
    }

    private function apply(string $email = 'buyer@shop.test'): object
    {
        $this->go('POST', '/trade/apply', ['biz' => 'Buyer Phones Ltd', 'name' => 'Bo Buyer', 'tel' => '07700 900123', 'email' => $email, 'addr' => '2 Sample Street, TE2 2ST', 'password' => self::PW])->assertOk();
        return DB::table('ra_trade_site_buyers')->where('email', $email)->first();
    }

    private function approved(array $terms = []): object
    {
        return Buyers::approve($this->site, (int) $this->owner->id, (int) $this->apply()->id, $terms);
    }

    private function order(array $more = [])
    {
        $l = $this->state()['lines'][0];
        return $this->go('POST', '/trade/order', $more + ['key' => (string) Str::uuid(), 'basket' => [$l['k'] => 1], 'ship' => 'std', 'pay' => 'bank', 'total' => $l['p'] + 600]);
    }

    private function asOwner(?User $u = null): void
    {
        $u ??= $this->owner;
        $url = $this->staff($u)->get('/pos/phones/trade-website/open')->assertRedirect()->headers->get('Location');
        $this->jar = [];
        $this->assertStringStartsWith('https://'.self::WEB.'/trade/owner?t=', $url);
        $this->assertStringStartsWith('https://'.self::WEB, $this->go('GET', substr($url, strlen('https://'.self::WEB)))->assertRedirect()->headers->get('Location'));
    }

    public function test_prices_leave_the_server_only_for_shops_the_owner_approved(): void
    {
        foreach (['/trade', '/trade/state'] as $uri) {
            $b = $this->go('GET', $uri)->assertOk()->getContent();
            $this->assertStringContainsString('iPhone 13 Pro Max', $b);
            foreach (['43117', '431.17', '33333', '333.33', $this->imei(1), 'North Supply'] as $no) $this->assertStringNotContainsString($no, $b);
        }
        $this->go('POST', '/trade/hold', ['basket' => ['1' => 1]])->assertForbidden();
        $b = $this->apply();
        $s = $this->state();
        $this->assertSame(['waiting', false], [$s['who'], isset($s['lines'][0]['p'])]);
        $this->go('POST', '/trade/order', ['key' => (string) Str::uuid(), 'basket' => ['1' => 1], 'ship' => 'std', 'pay' => 'bank', 'total' => 1])->assertForbidden();
        Buyers::approve($this->site, (int) $this->owner->id, (int) $b->id, []);
        $s = $this->state();
        $this->assertSame(['approved', 43117, 3, 'A', '128GB'], [$s['who'], $s['lines'][0]['p'], $s['lines'][0]['n'], $s['lines'][0]['g'], $s['lines'][0]['st']]);
        $this->assertArrayNotHasKey('pos', $s['lines'][0]);
        $this->assertStringNotContainsString('333', json_encode($s['lines']));
        Buyers::decide($this->site, (int) $this->owner->id, (int) $b->id, 'suspended');
        $s = $this->state();
        $this->assertSame(['suspended', false, []], [$s['who'], isset($s['lines'][0]['p']), $s['orders']]);
        Mail::assertNothingSent();
    }

    public function test_an_order_lands_in_the_pos_and_follows_through_to_the_invoice(): void
    {
        $b = $this->approved();
        $key = (string) Str::uuid();
        $id = $this->order(['key' => $key, 'po' => 'PO 7'])->assertOk()->json('order');
        $this->order(['key' => $key])->assertOk()->assertJson(['order' => $id]);
        $o = DB::table('ra_trade_site_orders')->sole();
        $p = DB::table('ra_phone_orders')->where('id', $o->ra_phone_order_id)->sole();
        $this->assertSame([$this->shop, (int) $b->ra_customer_id, 'open'], [(int) $p->ra_shop_id, (int) $p->ra_customer_id, $p->status]);
        $this->assertSame(2, $this->state()['lines'][0]['n'], 'an ordered phone is not offered again');
        $this->go('GET', "/trade/order/$id/invoice")->assertNotFound();
        $this->staff($this->owner)->get('/pos/phones/trade-website')->assertOk()->assertSee(Orders::ref($id))->assertSee('PO 7');
        $this->staff($this->owner)->post("/pos/phones/trade-website/order/$id", ['do' => 'sent'])->assertRedirect();
        $this->assertSame('placed', DB::table('ra_trade_site_orders')->value('stage'), 'nothing is sent before it is sold');
        $set = $this->staff($this->owner)->get('/pos/phones/sale?order='.$p->id)->assertOk()->getContent();
        $this->assertStringContainsString('"charge":"6.00"', $set);
        $this->staff($this->owner)->postJson('/pos/phones/sale', ['token' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'sale_type' => 'Wholesale', 'customer_id' => $b->ra_customer_id, 'order_id' => $p->id, 'pay' => 'bank', 'charge' => '6.00', 'charge_name' => 'Royal Mail standard', 'lines' => [['s' => $this->imei(1), 'p' => '431.17']], 'expect' => 43717])->assertOk();
        $this->assertSame(1, DB::table('ra_phone_order_sales')->where('ra_phone_order_id', $p->id)->count());
        $this->assertSame(2, $this->state()['lines'][0]['n'], 'the sold phone has left the website');
        $this->staff($this->owner)->post("/pos/phones/trade-website/order/$id", ['do' => 'sent', 'tracking' => 'AB12'])->assertRedirect();
        $s = $this->state()['orders'][0];
        $this->assertSame(['sent', 'AB12', true, false], [$s['stage'], $s['tracking'], $s['invoice'], $s['cancel']]);
        $this->assertSame('application/pdf', $this->go('GET', "/trade/order/$id/invoice")->assertOk()->headers->get('Content-Type'));
        $csv = $this->go('GET', "/trade/order/$id/phones.csv")->assertOk()->getContent();
        $this->assertStringContainsString($this->imei(1), $csv);
        $this->assertStringNotContainsString('333.33', $csv);
        $this->go('POST', "/trade/order/$id/received")->assertOk();
        $this->assertSame('received', $this->state()['orders'][0]['stage']);
        $this->jar = [];
        $this->apply('else@shop.test');
        DB::table('ra_trade_site_buyers')->where('email', 'else@shop.test')->update(['status' => 'approved', 'ra_customer_id' => $b->ra_customer_id]);
        $this->assertSame([], $this->state()['orders']);
        foreach (['invoice', 'phones.csv'] as $f) $this->go('GET', "/trade/order/$id/$f")->assertNotFound();
        $this->go('POST', "/trade/order/$id/cancel")->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_the_server_checks_price_stock_terms_and_ways_to_pay(): void
    {
        $b = $this->approved(['min' => '500', 'on_account' => 1, 'limit' => '900']);
        $k = $this->state()['lines'][0]['k'];
        $this->order(['total' => 100])->assertStatus(422)->assertJsonValidationErrors('total');
        $this->order()->assertStatus(422)->assertJsonValidationErrors('basket');
        $this->order(['basket' => [$k => 4], 'total' => 4 * 43117 + 600])->assertStatus(422)->assertJsonValidationErrors('basket');
        foreach (['now', 'boat'] as $s) $this->order(['ship' => $s])->assertStatus(422)->assertJsonValidationErrors('ship');
        $this->order(['pay' => 'card'])->assertStatus(422)->assertJsonValidationErrors('pay');
        $two = ['basket' => [$k => 2], 'total' => 2 * 43117, 'ship' => 'collect', 'pay' => 'account'];
        $this->order($two)->assertOk();
        $this->assertSame(90000 - 2 * 43117, $this->state()['me']['left']);
        $this->stock(10, 5);
        $this->order($two)->assertStatus(422)->assertJsonValidationErrors('pay');
        $id = (int) DB::table('ra_trade_site_orders')->value('id');
        $this->go('POST', "/trade/order/$id/cancel")->assertOk();
        $s = $this->state();
        $this->assertSame([90000, 8, 'cancelled'], [$s['me']['left'], $s['lines'][0]['n'], $s['orders'][0]['stage']]);
        $this->assertSame(1, DB::table('ra_trade_site_orders')->count());
    }

    public function test_a_phone_in_checkout_is_kept_for_that_shop_for_fifteen_minutes(): void
    {
        $this->approved();
        $k = $this->state()['lines'][0]['k'];
        $this->go('POST', '/trade/hold', ['basket' => [$k => 2]])->assertOk();
        $this->assertSame(3, $this->state()['lines'][0]['n']);
        $this->jar = [];
        $this->assertSame(1, $this->state()['lines'][0]['n']);
        $this->travel(16)->minutes();
        $this->assertSame(3, $this->state()['lines'][0]['n']);
    }

    public function test_only_the_owner_changes_settings_and_prices_and_the_pos_keeps_its_own(): void
    {
        $this->approved();
        foreach ([['setting', ['what' => 'colour', 'value' => 'navy']], ['price', ['key' => '1', 'price' => '1']], ['live', ['what' => 'trade', 'design' => 1, 'domain' => self::LIVE, 'yes' => true]]] as [$p, $d]) $this->go('POST', "/trade/$p", $d)->assertForbidden();
        $this->staff($this->rival)->get('/pos/phones/trade-website')->assertNotFound();
        $this->staff($this->rival)->get('/pos/phones/trade-website/open')->assertNotFound();
        $manager = User::forceCreate(['name' => 'Mia', 'email' => 'mia@example.test', 'password' => bcrypt('x'), 'ra_shop_id' => $this->shop, 'ra_role' => 'manager', 'ra_status' => 'active']);
        $this->staff($manager)->get('/pos/phones/trade-website/open')->assertForbidden();
        $this->asOwner();
        $s = $this->state();
        $this->assertSame(['owner', 43117], [$s['who'], $s['lines'][0]['pos']]);
        $k = $s['lines'][0]['k'];
        $this->go('POST', '/trade/setting', ['what' => 'colour', 'value' => 'navy'])->assertOk()->assertJsonPath('state.shop.colour.0', 'Navy');
        foreach (['ship.now', 'pays.card'] as $w) $this->go('POST', '/trade/setting', ['what' => $w, 'value' => '1'])->assertStatus(422);
        $this->go('POST', '/trade/price', ['key' => $k, 'price' => '440'])->assertOk()->assertJsonPath('state.lines.0.p', 44000);
        $this->assertSame(43117, (int) DB::table('ra_unit_details')->value('sale_pence'));
        $this->go('POST', '/trade/price', ['key' => $k, 'show' => false])->assertOk()->assertJsonPath('state.lines.0.hidden', true);
        $this->jar = [];
        $this->assertSame([], $this->state()['lines']);
        $this->asOwner($this->webOwner);
        $this->go('POST', '/trade/price', ['all' => true])->assertOk()->assertJsonPath('state.lines.0.p', 43117);
        $this->go('POST', '/trade/hold', ['basket' => [$k => 1]])->assertForbidden();
        DB::table('users')->where('id', $this->webOwner->id)->update(['ra_status' => 'suspended']);
        $this->assertSame('visitor', $this->state()['who']);
    }

    public function test_terms_and_privacy_start_from_the_retail_website_and_the_owner_may_change_them(): void
    {
        $this->assertNull($this->state()['shop']['terms']);
        DB::table('ra_shops')->where('id', $this->web)->update(['terms_url' => 'https://shop.test/terms', 'privacy_url' => 'https://shop.test/privacy']);
        $this->assertSame(['https://shop.test/terms', 'https://shop.test/privacy'], [$this->state()['shop']['terms'], $this->state()['shop']['privacy']]);
        $this->asOwner();
        foreach (['http://shop.test/b2b', 'javascript:alert(1)', 'our terms'] as $bad) $this->go('POST', '/trade/setting', ['what' => 'terms', 'value' => $bad])->assertStatus(422);
        $this->go('POST', '/trade/setting', ['what' => 'terms', 'value' => 'https://shop.test/b2b'])->assertOk()->assertJsonPath('state.shop.terms', 'https://shop.test/b2b')->assertJsonPath('state.shop.privacy', 'https://shop.test/privacy');
        $this->go('POST', '/trade/setting', ['what' => 'terms', 'value' => ''])->assertOk()->assertJsonPath('state.shop.terms', 'https://shop.test/terms');
    }

    public function test_the_owners_way_in_works_once_and_for_two_minutes(): void
    {
        $uri = fn () => substr($this->staff($this->owner)->get('/pos/phones/trade-website/open')->headers->get('Location'), strlen('https://'.self::WEB));
        $u = $uri();
        $this->jar = [];
        $this->assertStringEndsWith('/trade', $this->go('GET', $u)->assertRedirect()->headers->get('Location'));
        $this->assertSame('owner', $this->state()['who']);
        $this->jar = [];
        $this->go('GET', $u)->assertRedirect('https://pos.stock.example/pos/phones/trade-website/open');
        $this->assertSame('visitor', $this->state()['who']);
        $u = $uri();
        $this->travel(3)->minutes();
        $this->go('GET', $u);
        $this->assertSame('visitor', $this->state()['who']);
    }

    public function test_a_password_link_works_once_and_signs_other_browsers_out(): void
    {
        $b = $this->approved();
        $old = $this->jar;
        $t = substr(Buyers::link($this->site, (int) $this->owner->id, (int) $b->id), -48);
        $this->jar = [];
        $this->go('POST', '/trade/password', ['token' => $t, 'password' => 'another-long-one'])->assertOk()->assertJsonPath('state.who', 'approved');
        $this->go('POST', '/trade/password', ['token' => $t, 'password' => 'another-long-two'])->assertStatus(422);
        $this->jar = $old;
        $this->assertSame('visitor', $this->state()['who']);
        $this->go('POST', '/trade/sign-in', ['email' => $b->email, 'password' => self::PW])->assertStatus(422);
        $this->go('POST', '/trade/sign-in', ['email' => strtoupper($b->email), 'password' => 'another-long-one'])->assertOk();
        for ($i = 0; $i < 9; $i++) $r = $this->go('POST', '/trade/sign-in', ['email' => $b->email, 'password' => 'wrong-password']);
        $this->assertStringContainsString('Too many tries', $r->json('errors.email.0'));
    }

    public function test_the_retail_website_gets_the_button_and_only_its_owner_the_bar(): void
    {
        $r = $this->go('GET', '/')->assertOk()->getContent();
        $this->assertStringContainsString("a.href='/trade'", $r);
        $this->assertStringContainsString('const own=null', $r);
        $this->asOwner();
        $r = $this->go('GET', '/')->assertOk()->getContent();
        $this->assertStringContainsString('"domain":"shop-one.example"', $r);
        config(['ra_trade_site.enabled' => false]);
        $this->assertStringNotContainsString("a.href='/trade'", $this->go('GET', '/')->getContent());
        $this->go('GET', '/trade')->assertNotFound();
        $this->go('GET', '/trade/state')->assertNotFound();
    }

    public function test_go_live_adds_a_trade_folder_and_leaves_the_main_website_alone(): void
    {
        config(['ra_storefront_themes.self_golive_enabled' => true]);
        $this->assertStringContainsString("'~^/trade/(?=", file_get_contents(resource_path('frontend-package/index.php')), 'the folder\'s own slash must not loop');
        $before = $this->cp->files['/home/shopone/public_html'];
        $this->asOwner();
        $yes = ['what' => 'trade', 'design' => 2, 'domain' => self::LIVE, 'yes' => true];
        $this->go('POST', '/trade/live', ['yes' => false] + $yes)->assertStatus(422);
        $this->go('POST', '/trade/live', ['domain' => 'other.example'] + $yes)->assertStatus(422);
        $this->go('GET', '/trade', [], self::LIVE)->assertNotFound();
        // The check from outside fails: everything is taken away again.
        $this->go('POST', '/trade/live', $yes)->assertStatus(422);
        $this->assertSame([], $this->cp->files['/home/shopone/public_html/trade'] ?? []);
        $this->assertNull(DB::table('ra_trade_sites')->value('live_design'));
        $this->assertSame('disabled', DB::table('ra_frontend_sites')->where('host', self::LIVE)->value('status'));
        $this->net->https['https://shop-one.example/trade/'] = ['ok' => true, 'status' => 200, 'error' => null, 'body' => GoLive::mark(2)];
        $this->go('POST', '/trade/live', $yes)->assertOk()->assertJsonPath('state.live.design', 2);
        $this->assertSame(['index.html', '.htaccess'], array_values(array_diff(array_keys($this->cp->files['/home/shopone/public_html']), ['trade'])));
        $this->assertSame($before['index.html'], $this->cp->files['/home/shopone/public_html']['index.html']);
        $this->assertEqualsCanonicalizing(['ra-config.php', 'index.php', '.htaccess'], array_keys($this->cp->files['/home/shopone/public_html/trade']));
        DB::table('ra_frontend_sites')->where('host', self::LIVE)->update(['secret' => Crypt::encryptString('synthetic-secret')]);
        $this->jar = [];
        $this->go('GET', '/trade', [], self::LIVE)->assertOk()->assertSee(GoLive::mark(2), false)->assertDontSee('noindex');
        $home = $this->go('GET', '/', [], self::LIVE);
        $this->assertStringNotContainsString('ra-trade-site', (string) $home->getContent());
        $this->asOwner();
        $this->go('POST', '/trade/live', ['what' => 'off'] + $yes)->assertOk();
        $this->assertSame([], $this->cp->files['/home/shopone/public_html/trade']);
        $this->go('GET', '/trade', [], self::LIVE)->assertNotFound();
    }

    public function test_go_live_stops_when_the_main_website_already_uses_that_folder(): void
    {
        config(['ra_storefront_themes.self_golive_enabled' => true]);
        $this->cp->files['/home/shopone/public_html/trade'] = ['index.html' => 'THEIRS'];
        $this->asOwner();
        $r = $this->go('POST', '/trade/live', ['what' => 'trade', 'design' => 1, 'domain' => self::LIVE, 'yes' => true])->assertStatus(422);
        $this->assertStringContainsString('already has something', $r->json('errors.golive.0'));
        $this->assertSame(['index.html' => 'THEIRS'], $this->cp->files['/home/shopone/public_html/trade']);
    }

    public function test_emails_go_out_only_when_switched_on_and_live(): void
    {
        $this->approved();
        config(['ra_trade_site.emails' => true]);
        $this->assertFalse(Buyers::emails($this->site));
        DB::table('ra_trade_sites')->update(['live_design' => 1, 'live_host' => self::LIVE]);
        $this->assertTrue(Buyers::emails(TradeSite::forWeb($this->web)));
        DB::table('ra_shops')->where('id', $this->shop)->update(['test_copy' => 1]);
        TestCopy::flush();
        $this->assertFalse(Buyers::emails(TradeSite::forWeb($this->web)));
        Mail::assertNothingSent();
    }

    public function test_pictures_and_scripts_come_from_the_list_only(): void
    {
        // Both designs travel inside the page, so a lost request can not leave one half dressed.
        $page = $this->go('GET', '/trade')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script nonce="" src', $page); $this->assertDoesNotMatchRegularExpression('~<script[^>]+src=|rel="stylesheet"~', $page); $this->assertSame(2, substr_count($page, ' data-css="'));
        foreach (['trade.js' => 'application/javascript', 'banners.js' => 'application/javascript', 'banners.css' => 'text/css', 'design-2.css' => 'text/css', 'manrope.woff2' => 'font/woff2'] as $n => $t) {
            $r = $this->go('GET', "/trade/assets/$n")->assertOk();
            $this->assertStringStartsWith($t, $r->headers->get('Content-Type'));
            $this->assertStringContainsString('max-age=604800', $r->headers->get('Cache-Control'));
        }
        foreach (['pictures.json', '..%2F.env', 'nothing.png', 'config.php'] as $n) $this->go('GET', "/trade/assets/$n")->assertNotFound();
    }
}
