<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\RaStorefrontOnlinePay;
use App\Services\RaStripePaymentService;
use App\Services\StorefrontRequests;
use App\Support\RaFrontendSites;
use App\Support\StorefrontTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mockery;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Tests\TestCase;

/** Owner, 22 Dec 2026: Apple Pay and Google Pay switched on or off from Website Management. Stripe is a stub: no network, no charge. */
final class RaWebsiteWalletsTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private const HOST = 'www.sample-retail.example';
    private string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    private int $shop; private int $branch; private int $product; private User $owner;
    private array $created = [];
    private ?Session $retrieved = null;
    private array $configs = [];
    private array $usual = ['card' => 'on', 'apple_pay' => 'on', 'google_pay' => 'on', 'klarna' => 'on', 'link' => 'off'];
    private bool $refuse = false;
    private bool $gone = false;
    private bool $charges = true;
    private bool $badKey = false;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        Mail::fake();
        $now = ['created_at' => now(), 'updated_at' => now()];
        config(['app.url' => 'https://pos.example.test', 'ra_stripe.mode' => 'test', 'ra_stripe.checkout_enabled' => true,
            'ra_financial.actions_enabled' => true, 'ra_stripe.website_checkout' => true, 'ra_stripe.website_wallets' => true]);
        $this->shop = DB::table('ra_shops')->insertGetId(['name' => 'Sample Retail', 'slug' => 'sample-retail', 'contact_email' => 'r@example.test', 'status' => 'approved'] + $now);
        $this->branch = DB::table('ra_branches')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Sample High St', 'is_active' => 1] + $now);
        DB::table('ra_frontend_sites')->insert(['host' => self::HOST, 'slug' => 'sample-retail-site', 'ra_shop_id' => $this->shop, 'default_branch_id' => $this->branch,
            'secret' => Crypt::encryptString($this->secret), 'status' => 'active', 'storefront_enabled' => true, 'assets_version' => 1] + $now);
        DB::table('ra_storefront_domains')->insert(['ra_shop_id' => $this->shop, 'domain' => StorefrontTenant::normalise(self::HOST), 'default_branch_id' => $this->branch] + $now);
        $this->product = DB::table('ra_products')->insertGetId(['ra_shop_id' => $this->shop, 'sku' => 'CASE-1', 'name' => 'Sample case', 'price_pence' => 1200, 'cost_pence' => 100,
            'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
        $cat = DB::table('ra_catalog_categories')->insertGetId(['ra_shop_id' => $this->shop, 'name' => 'Accessories', 'channel' => 'accessories', 'active' => true] + $now);
        DB::table('ra_catalog_product_details')->insert(['ra_shop_id' => $this->shop, 'product_id' => $this->product, 'category_id' => $cat, 'channel' => 'accessories'] + $now);
        DB::table('ra_stocks')->insert(['ra_shop_id' => $this->shop, 'ra_branch_id' => $this->branch, 'ra_product_id' => $this->product, 'quantity' => 20] + $now);
        $this->owner = User::query()->forceCreate(['name' => 'Owner', 'email' => 'owner@retail.test', 'password' => bcrypt('x-long-password-1'),
            'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        // The shop's own Stripe keys, switched on, and card switched on for website Buy.
        DB::table('ra_stripe_settings')->insert(['ra_shop_id' => $this->shop, 'mode' => 'test', 'publishable_key' => 'pk_test_sample123',
            'secret_key_encrypted' => Crypt::encryptString('sk_test_sample123'), 'enabled' => 1] + $now);
        DB::table('ra_payment_method_settings')->insert(['ra_shop_id' => $this->shop, 'mode' => 'test', 'method' => 'card', 'enabled' => 1] + $now);
        DB::table('ra_workflow_payment_methods')->insert(['ra_shop_id' => $this->shop, 'workflow' => 'buy', 'method' => 'card', 'allowed' => 1] + $now);
        $this->stubStripe();
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function stubStripe(): void
    {
        $test = $this;
        $sessions = Mockery::mock();
        $sessions->shouldReceive('create')->andReturnUsing(function (array $params, array $opts) use ($test) {
            if ($test->gone && isset($params['payment_method_configuration'])) throw \Stripe\Exception\InvalidRequestException::factory('No such configuration', 400, null, null, null, 'resource_missing', 'payment_method_configuration');
            $test->created[] = [$params, $opts];
            return Session::constructFrom(['id' => 'cs_test_web'.count($test->created), 'object' => 'checkout.session', 'status' => 'open',
                'payment_status' => 'unpaid', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_web'.count($test->created)]);
        });
        $sessions->shouldReceive('retrieve')->andReturnUsing(fn () => $test->retrieved);
        $client = Mockery::mock(StripeClient::class);
        $client->checkout = (object) ['sessions' => $sessions];
        $make = fn (string $id, array $set, bool $default) => \Stripe\PaymentMethodConfiguration::constructFrom(['id' => $id, 'object' => 'payment_method_configuration', 'active' => true, 'is_default' => $default, 'application' => null]
            + array_map(fn ($v) => ['available' => true, 'display_preference' => ['preference' => $v, 'value' => $v]], $set));
        $write = function (string $id, array $p) use ($test, $make) {
            if ($test->refuse) throw \Stripe\Exception\InvalidRequestException::factory('No', 400);
            $test->configs[$id] = $p;
            return $make($id, array_map(fn ($v) => $v['display_preference']['preference'], array_filter($p, 'is_array')), false);
        };
        $pmc = Mockery::mock();
        $pmc->shouldReceive('all')->andReturnUsing(fn () => (object) ['data' => [$make('pmc_usual', $test->usual, true)]]);
        $pmc->shouldReceive('create')->andReturnUsing(fn ($p) => $write('pmc_web'.(count($test->configs) + 1), $p));
        $pmc->shouldReceive('update')->andReturnUsing(fn ($id, $p) => $write($id, $p));
        $client->paymentMethodConfigurations = $pmc;
        $accounts = Mockery::mock();
        $accounts->shouldReceive('retrieve')->andReturnUsing(function () use ($test) {
            if ($test->badKey) throw \Stripe\Exception\AuthenticationException::factory('Invalid API Key', 401);
            return \Stripe\Account::constructFrom(['id' => 'acct_sample', 'charges_enabled' => $test->charges]);
        });
        $client->accounts = $accounts;
        $this->partialMock(RaStripePaymentService::class, fn ($m) => $m->shouldReceive('clientForShop')->andReturn($client));
    }

    private function signed(string $method, string $uri): array
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, self::HOST, $method, $uri, '203.0.113.9'), $this->secret);
        return ['X-RA-Site' => self::HOST, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9'];
    }

    private function order(): \Illuminate\Testing\TestResponse
    {
        $res = $this->withHeaders($this->signed('POST', '/shop-request.php') + ['Origin' => 'https://'.self::HOST])->postJson(self::ORIGIN.'/shop-request.php', [
            'key' => (string) Str::uuid(), 'type' => 'buy', 'method' => 'store', 'name' => 'Sam Sample', 'email' => 'sam@example.test', 'phone' => '07000000000',
            'terms' => true, 'items' => [['id' => 'stock-'.$this->product, 'qty' => 2, 'price' => 1200]], 'total' => 2400]);
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        return $res;
    }

    private function row(string $ref): object
    {
        return DB::table('ra_storefront_requests')->where('reference', $ref)->first();
    }

    private function saveWallets(array $on)
    {
        return $this->actingAs($this->owner)->post(route('ra.website.settings.wallets.save'), $on);
    }

    private function pref(string $id, string $m): ?string
    {
        return $this->configs[$id][$m]['display_preference']['preference'] ?? null;
    }

    public function test_until_a_shop_saves_its_stripe_account_decides_as_before(): void
    {
        $this->actingAs($this->owner)->get(route('ra.website.settings.payments'))->assertOk()->assertSee('Your Stripe account decides until you save here.');
        $this->order()->assertOk();
        $this->assertArrayNotHasKey('payment_method_configuration', $this->created[0][0]);
        config(['ra_stripe.website_wallets' => false]);
        $this->actingAs($this->owner)->get(route('ra.website.settings.payments'))->assertOk()->assertDontSee('data-wallets', false);
        $this->saveWallets(['apple_pay' => 1])->assertNotFound();
    }

    public function test_the_choice_reaches_the_payment_page_and_keeps_the_other_methods(): void
    {
        $this->saveWallets(['google_pay' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['off', 'on', 'on', 'on', 'off'], array_map(fn ($m) => $this->pref('pmc_web1', $m), ['apple_pay', 'google_pay', 'card', 'klarna', 'link']));
        $this->assertNotNull($this->order()->assertOk()->json('payUrl'));
        $this->assertSame('pmc_web1', $this->created[0][0]['payment_method_configuration']);
        $this->assertArrayNotHasKey('payment_method_types', $this->created[0][0]);
        $this->actingAs($this->owner)->get(route('ra.website.settings.payments'))->assertSee('Your website uses this choice.');
        // Changing it again updates the same setting; the shop's usual one is never written.
        $this->saveWallets(['apple_pay' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['pmc_web1'], array_keys($this->configs));
        $this->assertSame(['on', 'off'], [$this->pref('pmc_web1', 'apple_pay'), $this->pref('pmc_web1', 'google_pay')]);
        // The full payment form on the same page carries its ticks over as well.
        $this->actingAs($this->owner)->post(route('ra.website.settings.payments.save'), ['methods' => ['card' => 1, 'google_pay' => 1], 'workflow' => ['buy' => ['card' => 1, 'google_pay' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(['off', 'on'], [$this->pref('pmc_web1', 'apple_pay'), $this->pref('pmc_web1', 'google_pay')]);
        // Klarna switched off in Stripe is followed by the daily refresh; the wallets stay as chosen.
        $this->usual['klarna'] = 'off'; $this->usual['apple_pay'] = 'on';
        $this->artisan('ra:website-wallets-refresh')->assertSuccessful();
        $this->assertSame(['off', 'off'], [$this->pref('pmc_web1', 'klarna'), $this->pref('pmc_web1', 'apple_pay')]);
    }

    public function test_when_stripe_says_no_nothing_changes(): void
    {
        $this->refuse = true;
        $this->saveWallets(['apple_pay' => 1])->assertSessionHasErrors('wallets');
        $this->assertSame(0, DB::table('ra_website_wallets')->count());
        $this->assertFalse(DB::table('ra_payment_method_settings')->where('method', 'apple_pay')->exists());
    }

    public function test_a_customer_can_still_pay_if_the_setting_is_gone_or_the_stripe_account_changed(): void
    {
        $this->saveWallets(['apple_pay' => 1]);
        $this->gone = true;
        $this->assertNotNull($this->order()->assertOk()->json('payUrl'));
        $this->assertArrayNotHasKey('payment_method_configuration', $this->created[0][0]);
        $this->gone = false;
        DB::table('ra_stripe_settings')->update(['secret_key_encrypted' => Crypt::encryptString('sk_test_other456')]);
        $this->assertNotNull($this->order()->assertOk()->json('payUrl'));
        $this->assertArrayNotHasKey('payment_method_configuration', $this->created[1][0]);
        $this->actingAs($this->owner)->get(route('ra.website.settings.payments'))->assertSee('Save again to use this choice.');
    }

    public function test_only_the_owner_and_only_with_card_payments_on(): void
    {
        $manager = User::query()->forceCreate(['name' => 'M', 'email' => 'm@retail.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($manager)->post(route('ra.website.settings.wallets.save'), ['apple_pay' => 1])->assertForbidden();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other', 'contact_email' => 'o@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $o = User::query()->forceCreate(['name' => 'O', 'email' => 'o@retail.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($o)->post(route('ra.website.settings.wallets.save'), ['apple_pay' => 1])->assertSessionHasErrors('wallets');
        $this->assertSame([], $this->configs);
        $this->actingAs($o)->get(route('ra.website.settings.payments'))->assertOk()->assertSee('Online card payments are off for your website');
    }

    private function cardsOff(): void
    {
        DB::table('ra_stripe_settings')->update(['enabled' => 0]);
        DB::table('ra_payment_method_settings')->delete();
        DB::table('ra_workflow_payment_methods')->delete();
    }

    public function test_one_button_switches_card_payments_on_and_off(): void
    {
        $this->cardsOff();
        $url = '/pos/website/settings/card-payments'; $page = '/pos/website/settings/payments';
        $pay = fn () => app(RaStorefrontOnlinePay::class)->available($this->shop);
        $this->actingAs($this->owner)->get($page)->assertOk()->assertSee('Switch on card payments')->assertSee('data-cards="ready"', false);
        $this->post($url, ['on' => 1])->assertSessionHasErrors('understood');
        $this->assertFalse($pay());
        // Stripe is asked first; either refusal changes nothing.
        $this->badKey = true;
        $this->post($url, ['on' => 1, 'understood' => 1])->assertRedirect($page)->assertSessionHasErrors('card_payments');
        $this->badKey = false; $this->charges = false;
        $this->post($url, ['on' => 1, 'understood' => 1])->assertSessionHasErrors('card_payments');
        $this->assertFalse($pay());
        $this->assertSame(0, (int) DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop)->value('enabled'));
        $this->charges = true;
        $this->post($url, ['on' => 1, 'understood' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($pay());
        $this->post($url, ['on' => 1, 'understood' => 1])->assertSessionHasNoErrors(); // pressing twice is harmless
        $this->get($page)->assertSee('data-cards="on"', false)->assertSee('test mode, so no real money')->assertDontSee('sk_test_sample123');
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'website.card_payments_switched')->count());
        $this->assertSame([], $this->created); // no payment was started
        $this->post($url, ['on' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($pay());
        $this->assertSame(1, (int) DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop)->value('enabled')); // POS links stay as they were
    }

    public function test_card_button_is_for_the_owner_and_needs_keys_and_the_platform_switch(): void
    {
        $this->cardsOff();
        $url = '/pos/website/settings/card-payments'; $page = '/pos/website/settings/payments';
        $now = ['created_at' => now(), 'updated_at' => now()];
        $manager = User::query()->forceCreate(['name' => 'M', 'email' => 'm2@retail.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'manager', 'ra_status' => 'active', 'ra_shop_id' => $this->shop]);
        $this->actingAs($manager)->post($url, ['on' => 1, 'understood' => 1])->assertForbidden();
        $other = DB::table('ra_shops')->insertGetId(['name' => 'Other', 'slug' => 'other-cards', 'contact_email' => 'o@example.test', 'status' => 'approved'] + $now);
        $o = User::query()->forceCreate(['name' => 'O', 'email' => 'o2@retail.test', 'password' => bcrypt('x-long-password-1'), 'ra_role' => 'owner', 'ra_status' => 'active', 'ra_shop_id' => $other]);
        $this->actingAs($o)->get($page)->assertOk()->assertSee('Connect Stripe')->assertDontSee('name="on" value="1"', false);
        $this->post($url, ['on' => 1, 'understood' => 1])->assertSessionHasErrors('card_payments');
        $this->assertSame(0, (int) DB::table('ra_stripe_settings')->where('ra_shop_id', $this->shop)->value('enabled')); // the first shop is untouched
        config(['ra_stripe.website_checkout' => false]);
        $this->actingAs($this->owner)->get($page)->assertOk()->assertSee('data-cards="unavailable"', false);
        $this->post($url, ['on' => 1, 'understood' => 1])->assertSessionHasErrors('card_payments');
    }
}
