<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\{RaExchangeCheckout, RaExchangePayouts, RaPilotExchange, RaTradeConditions, StorefrontCatalogue, StorefrontRequests};
use App\Support\{RaFrontendSites, StorefrontTenant};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Crypt, DB, Log};
use Illuminate\Support\Str;
use Tests\TestCase;

/** The combined Buy and Sell checkout on another shop's test website (RA_BUY_SELL_SHOPS), without Phone Labs' switches. */
class RaBuySellCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'testweb.5gconnect.co.uk';
    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private const SHOP = 19;
    private const BRANCH = 23;
    private const BANK = ['name' => 'Sample Person', 'sort' => '00-00-00', 'account' => '00000000'];
    private int $phone;
    private int $case;
    private int $offer;
    private int $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['ra_exchange.shops' => '19', 'ra_exchange.enabled' => false, 'ra_exchange.reconcile' => false, 'ra_phone_trade.shops' => '24',
            'ra_financial.actions_enabled' => true, 'ra_stripe.mode' => 'test']);
        RaFrontendSites::forgetInstalled();
        $now = ['created_at' => now(), 'updated_at' => now()];
        $shop = ['ra_shop_id' => self::SHOP];
        DB::table('ra_shops')->insert(['id' => self::SHOP, 'name' => 'Sample Shop', 'slug' => 'sample', 'contact_email' => 'shop@example.test', 'status' => 'approved'] + $now);
        DB::table('ra_branches')->insert($shop + ['id' => self::BRANCH, 'name' => 'Main', 'is_active' => 1] + $now);
        $site = $shop + ['default_branch_id' => self::BRANCH] + $now;
        DB::table('ra_frontend_sites')->insert($site + ['host' => self::HOST, 'slug' => 'sample', 'secret' => Crypt::encryptString('local-only'),
            'status' => 'active', 'storefront_enabled' => true, 'preview_only' => false, 'assets_version' => 1]);
        DB::table('ra_storefront_domains')->insert($site + ['domain' => self::HOST]);
        $this->actor = $this->person('owner')->id;
        $type = DB::table('ra_device_types')->insertGetId($shop + ['name' => 'Phone'] + $now);
        $brand = DB::table('ra_device_brands')->insertGetId($shop + ['device_type_id' => $type, 'name' => 'Example'] + $now);
        $model = fn (string $name) => DB::table('ra_catalog_devices')->insertGetId($shop + ['device_type_id' => $type, 'device_brand_id' => $brand,
            'device_type' => 'Phone', 'brand' => 'Example', 'model' => $name, 'active' => 1] + $now);
        [$new, $old] = [$model('Example Phone 13'), $model('Example Phone 11')];
        $conditions = app(RaTradeConditions::class);
        $good = $conditions->save(self::SHOP, $this->actor, ['name' => 'Good', 'bullets' => 'Works fully', 'scope_mode' => 'global', 'scopes' => []]);
        $this->offer = DB::table('ra_sell_valuations')->insertGetId($shop + ['device_id' => $old, 'storage_gb' => 128, 'offer_pence' => 9000,
            'publish_website' => true, 'active' => 1] + $conditions->valuationFields(self::SHOP, $old, $good, ['storage_gb' => 128, 'memory_gb' => null, 'colour' => '']) + $now);
        foreach (['buy' => ['Example Phone 13', 20000, 'Mobile Phones', $new], 'accessories' => ['Matching case', 1200, 'Cases', null]] as $channel => [$name, $price, $cat, $device]) {
            $id = DB::table('ra_products')->insertGetId($shop + ['sku' => $channel, 'name' => $name, 'price_pence' => $price, 'cost_pence' => 100,
                'vat_bps' => 2000, 'serialized' => false, 'is_active' => true, 'publish_website' => true] + $now);
            $category = DB::table('ra_catalog_categories')->insertGetId($shop + ['name' => $cat, 'channel' => $channel, 'active' => true] + $now);
            DB::table('ra_catalog_product_details')->insert($shop + ['product_id' => $id, 'category_id' => $category, 'channel' => $channel, 'device_id' => $device] + $now);
            DB::table('ra_stocks')->insert($shop + ['ra_branch_id' => self::BRANCH, 'ra_product_id' => $id, 'quantity' => 2] + $now);
            $channel === 'buy' ? $this->phone = $id : $this->case = $id;
        }
        DB::table('ra_accessory_model_links')->insert($shop + ['product_id' => $this->case, 'device_id' => $new]);
    }

    protected function tearDown(): void
    {
        StorefrontTenant::reset();
        parent::tearDown();
    }

    private function person(string $role, int $shop = self::SHOP): User
    {
        $u = User::query()->forceCreate(['ra_shop_id' => $shop, 'name' => ucfirst($role), 'email' => $role.$shop.'@example.test', 'password' => bcrypt('test'), 'ra_role' => $role, 'ra_status' => 'active']);
        if ($role !== 'owner') DB::table('ra_branch_user')->insert(['ra_shop_id' => $shop, 'ra_branch_id' => self::BRANCH, 'user_id' => $u->id]);
        return $u;
    }

    private function signed(string $method, string $uri, string $host = self::HOST): array
    {
        $ts = (string) time();
        $sig = hash_hmac('sha256', RaFrontendSites::signatureBase($ts, $host, $method, $uri, '203.0.113.9'), 'local-only');
        return ['X-RA-Site' => $host, 'X-RA-Ts' => $ts, 'X-RA-Sig' => $sig, 'X-RA-Client-IP' => '203.0.113.9', 'Origin' => 'https://'.$host];
    }

    private function page(string $uri = '/', string $host = self::HOST)
    {
        $this->flushHeaders();
        return $this->withHeaders($this->signed('GET', $uri, $host))->get(self::ORIGIN.$uri);
    }

    private function customer(array $data, string $host = self::HOST)
    {
        $this->flushHeaders();
        return $this->withHeaders($this->signed('POST', '/shop-request.php', $host))->postJson(self::ORIGIN.'/shop-request.php', $data);
    }

    /** The phone is £200. The old one is worth whatever makes the balance $net. */
    private function order(int $net, ?string $choice = null): array
    {
        DB::table('ra_sell_valuations')->where('id', $this->offer)->update(['offer_pence' => 20000 - $net]);
        StorefrontTenant::use(self::SHOP, self::BRANCH, self::HOST);
        $trade = StorefrontCatalogue::selectedTradeOffer('sell-'.$this->offer);
        StorefrontTenant::reset();
        $choice ??= $net > 0 ? 'pay_at_store' : ($net < 0 ? 'bank' : null);
        return ['type' => 'exchange', 'key' => (string) Str::uuid(), 'method' => 'store', 'branch' => self::BRANCH, 'name' => 'Sample Person', 'phone' => '07700900001',
            'email' => 'person@example.test', 'terms' => true, 'ownership' => true, 'model' => $trade['id'], 'condition_id' => $trade['conditionId'], 'offer_version' => $trade['offerVersion'],
            'items' => [['id' => 'stock-'.$this->phone, 'qty' => 1, 'price' => 20000]], 'net_pence' => $net, 'choice' => $choice] + ($choice === 'bank' ? ['bank' => self::BANK] : []);
    }

    private function staff(object $row, string $decision, array $input = [], ?User $who = null)
    {
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        return $this->actingAs($who ?? User::findOrFail($this->actor))->post(route('ra.storefront.update', $row->id), ['decision' => $decision] + $input);
    }

    private function row(string $ref): object
    {
        return StorefrontRequests::table()->where('reference', $ref)->first();
    }

    private function check(object $row, array $more = [])
    {
        return $this->staff($row, 'confirm_inspection', ['serial' => '350000000000014', 'id_checked' => true] + $more);
    }

    public function test_off_by_default_and_only_on_a_named_shops_signed_test_website(): void
    {
        $this->assertSame('0', (string) (require config_path('ra_exchange.php'))['shops']);
        config(['ra_exchange.shops' => '0']);
        $this->page()->assertOk()->assertDontSee('exchange-order', false);
        $this->customer($this->order(11000))->assertStatus(422);
        config(['ra_exchange.shops' => '20,3']);
        $this->assertSame([20], RaPilotExchange::shops()); // Phone Labs has its own two switches
        $this->page()->assertDontSee('exchange-order', false);
        config(['ra_exchange.shops' => ' 19 , 20']);
        $this->page()->assertSee('exchange-order', false);
        // A main website, a preview and a switched-off website never get it.
        $main = '5gconnect.example';
        DB::table('ra_frontend_sites')->update(['host' => $main]);
        DB::table('ra_storefront_domains')->update(['domain' => $main]);
        $this->page('/', $main)->assertOk()->assertDontSee('exchange-order', false);
        $this->customer($this->order(11000), $main)->assertStatus(422);
        DB::table('ra_frontend_sites')->update(['host' => self::HOST, 'preview_only' => true]);
        DB::table('ra_storefront_domains')->update(['domain' => self::HOST]);
        $this->customer($this->order(11000))->assertForbidden();
        $this->assertSame(0, StorefrontRequests::table()->count());
    }

    public function test_the_page_no_longer_says_a_purchase_and_a_sale_are_separate(): void
    {
        config(['ra_quick_models.all_testwebs' => true, 'ra_quick_models.full_name' => true]);
        $on = $this->page()->assertOk()->assertSee('raq-picker', false)->assertSee('Sell your old device too', false)->getContent();
        $this->assertStringNotContainsString('separate requests', $on);
        $this->assertStringNotContainsString('separate purchase', $on);
        config(['ra_exchange.shops' => '0']);
        $this->assertStringNotContainsString('Sell your old device too', $this->page()->getContent());
    }

    public function test_counter_fallback_never_overrides_an_explicit_switch_or_buy_policy(): void
    {
        $now = ['created_at' => now(), 'updated_at' => now(), 'ra_shop_id' => self::SHOP, 'method' => 'pay_at_store'];
        DB::table('ra_payment_method_settings')->insert(['mode' => 'test', 'enabled' => 0] + $now);
        $this->customer($this->order(11000))->assertStatus(422);
        DB::table('ra_payment_method_settings')->update(['enabled' => 1]);
        DB::table('ra_workflow_payment_methods')->insert(['workflow' => 'buy', 'allowed' => 0] + $now);
        $this->customer($this->order(10))->assertStatus(422);
        $this->assertFalse(RaPilotExchange::takes(self::SHOP, 'pay_at_store'));
        $this->assertSame(2, (int) DB::table('ra_stocks')->where('ra_product_id', $this->phone)->value('quantity'));
        DB::table('ra_workflow_payment_methods')->update(['allowed' => 1]);
        $this->customer($this->order(10))->assertOk()->assertJsonPath('choice', 'pay_at_store');
    }

    public function test_klarna_applies_to_the_final_balance_only_within_the_signed_checkout_limits(): void
    {
        foreach ([99 => false, 100 => true, 800000 => true, 800001 => false] as $net => $expected) {
            $this->assertSame($expected, RaPilotExchange::amountAllowed('klarna', $net));
        }
        $this->assertTrue(RaPilotExchange::amountAllowed('card', 30));
        $this->assertFalse(RaPilotExchange::amountAllowed('card', 29));
    }

    public function test_a_shop_without_online_payment_takes_the_balance_at_the_counter(): void
    {
        $this->customer($this->order(11000, 'card'))->assertStatus(422);
        $ref = $this->customer($this->order(11000))->assertOk()->assertJsonPath('choice', 'pay_at_store')->assertJsonPath('direction', 'pay')->assertJsonMissingPath('payUrl')->json('ref');
        $row = $this->row($ref);
        $this->assertSame(1, (int) DB::table('ra_stocks')->where('ra_product_id', $this->phone)->value('quantity'));
        $this->staff($row, 'settle_exchange', ['confirmed' => true, 'counter_method' => 'cash'])->assertSessionHasErrors(); // the device is checked first
        $this->check($row)->assertSessionHasNoErrors();
        $this->assertSame('payment_due', $this->row($ref)->status);
        for ($i = 0; $i < 2; $i++) $this->staff($row, 'settle_exchange', ['confirmed' => true, 'counter_method' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('settled', $this->row($ref)->status);
        $this->assertSame([20000], DB::table('ra_sales')->where('ra_shop_id', self::SHOP)->pluck('total_pence')->map('intval')->all());
        $this->assertSame(11000, (int) DB::table('ra_payments')->where('method', 'cash')->sum('amount_pence'));
        $this->assertSame(9000, (int) DB::table('ra_payments')->where('method', 'trade_in')->sum('amount_pence'));
        // No phone trade pages at this shop, so the old device goes straight into stock, off the website.
        $this->assertSame('in_stock', DB::table('ra_serial_units')->where('serial', '350000000000014')->value('status'));
        $this->assertSame(0, (int) DB::table('ra_products')->where('ra_shop_id', self::SHOP)->whereNotIn('id', [$this->phone, $this->case])->max('publish_website'));
        $this->customer(['action' => 'exchange_status', 'ref' => $ref, 'email' => 'person@example.test'])->assertOk()->assertJsonPath('status', 'settled')->assertJsonPath('payUrl', null);
    }

    public function test_an_even_swap_moves_no_money(): void
    {
        $ref = $this->customer($this->order(0))->assertOk()->assertJsonPath('direction', 'even')->assertJsonPath('choice', null)->json('ref');
        $row = $this->row($ref);
        $this->check($row)->assertSessionHasNoErrors();
        $this->staff($row, 'settle_exchange', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('settled', $this->row($ref)->status);
        $this->assertSame(0, DB::table('ra_account_money')->count());
        $this->assertSame(0, (int) DB::table('ra_payments')->where('method', '!=', 'trade_in')->count());
    }

    public function test_bank_details_are_locked_shown_only_to_the_payer_and_deleted_once_paid(): void
    {
        Log::spy();
        $bank = ['name' => 'Secret Holder', 'sort' => '12-34-56', 'account' => '87654321'];
        $order = ['bank' => $bank] + $this->order(-5000);
        foreach ([['sort' => '12-34'], ['account' => '1234'], ['name' => '']] as $bad) {
            $answer = $this->customer(['key' => (string) Str::uuid(), 'bank' => $bad + $bank] + $order)->assertStatus(422)->getContent();
            $this->assertStringNotContainsString('87654321', $answer);
        }
        $this->customer(['bank' => null] + $order)->assertStatus(422);
        $response = $this->customer($order)->assertOk()->assertJsonPath('direction', 'receive')->assertJsonMissingPath('bank');
        $row = $this->row($response->json('ref'));
        // The same request again keeps one order, and the details typed last.
        $this->customer(['bank' => ['account' => '11223344'] + $bank] + $order)->assertOk()->assertJsonPath('ref', $row->reference);
        $this->customer($order)->assertOk();
        $this->assertSame(1, DB::table(RaExchangePayouts::TABLE)->count());
        $hidden = function () use ($row) {
            foreach (['ra_storefront_requests', 'ra_audit_logs', RaExchangePayouts::TABLE] as $table) {
                $all = json_encode(DB::table($table)->get());
                foreach (['87654321', '123456', '12-34-56', 'Secret Holder'] as $secret) $this->assertStringNotContainsString($secret, $all, $table);
            }
            $this->app['url']->forceRootUrl(config('app.url'));
            $this->flushHeaders();
            $this->actingAs(User::findOrFail($this->actor))->get(route('ra.storefront.inbox'))->assertOk()->assertSee($row->reference)->assertDontSee('87654321')->assertDontSee('Secret Holder');
        };
        $hidden();
        $this->staff($row, 'show_bank_details')->assertSessionHasErrors(); // not before the device is checked
        $this->check($row)->assertSessionHasNoErrors();
        $hidden();
        $manager = $this->person('manager');
        foreach (['cashier' => 404, 'staff' => 403] as $role => $code) $this->staff($row, 'show_bank_details', [], $this->person($role))->assertStatus($code);
        DB::table('ra_shops')->insert(['id' => 20, 'name' => 'Other', 'slug' => 'other', 'contact_email' => 'other@example.test', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now()]);
        $this->staff($row, 'show_bank_details', [], $this->person('owner', 20))->assertNotFound();
        $shown = $this->staff($row, 'show_bank_details', [], $manager)->assertOk()->assertSee('87654321')->assertSee('12-34-56')->assertSee('Secret Holder')->assertSee('£50.00')
            ->assertHeader('X-Frame-Options', 'DENY')->assertDontSee('<script', false)->assertDontSee('ra-eva', false);
        $this->assertStringContainsString('no-store', $shown->headers->get('Cache-Control'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'exchange.bank_details_viewed')->where('actor_id', $manager->id)->count());
        $this->staff($row, 'settle_exchange', ['confirmed' => true])->assertSessionHasErrors(); // the transfer reference is needed
        $this->assertSame(1, DB::table(RaExchangePayouts::TABLE)->count());
        $this->staff($row, 'settle_exchange', ['confirmed' => true, 'payout_reference' => 'LOCAL-1'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table(RaExchangePayouts::TABLE)->count());
        $this->assertSame(5000, (int) DB::table('ra_account_money')->where('direction', 'out')->sum('pence'));
        $this->staff($row, 'show_bank_details')->assertSessionHasErrors();
        $hidden();
        Log::shouldNotHaveReceived('error');
    }

    public function test_details_are_taken_only_when_the_shop_owes_and_never_kept_long(): void
    {
        $this->customer(['bank' => self::BANK] + $this->order(11000))->assertOk();
        $this->customer(['bank' => self::BANK] + $this->order(0))->assertOk();
        $this->assertSame(0, DB::table(RaExchangePayouts::TABLE)->count());
        DB::table('ra_stocks')->update(['quantity' => 5]);
        $cash = $this->customer(['bank' => self::BANK] + $this->order(-5000, 'cash'))->assertOk()->json('ref');
        $this->assertFalse(RaExchangePayouts::has($this->row($cash)));
        // Cancelled: gone at once.
        $row = $this->row($this->customer($this->order(-5000))->json('ref'));
        $this->assertTrue(RaExchangePayouts::has($row));
        $this->staff($row, 'cancelled')->assertSessionHasNoErrors();
        $this->assertFalse(RaExchangePayouts::has($row));
        // Forgotten about: gone after 30 days, even with the switch off.
        $row = $this->row($this->customer($this->order(-5000))->json('ref'));
        config(['ra_exchange.shops' => '0']);
        $this->artisan('ra:exchange-payment-reconcile')->assertExitCode(0);
        $this->assertTrue(RaExchangePayouts::has($row));
        $this->travel(31)->days();
        $this->artisan('ra:exchange-payment-reconcile')->assertExitCode(0);
        $this->assertFalse(RaExchangePayouts::has($row));
    }

    public function test_the_price_can_change_at_the_check_with_the_customers_yes(): void
    {
        DB::table('ra_stocks')->update(['quantity' => 5]);
        // Worth less than quoted, so the shop no longer owes anything: the bank details go too.
        $row = $this->row($this->customer($this->order(-5000))->json('ref'));
        $this->check($row, ['agreed_price' => '150'])->assertSessionHasErrors('price_agreed');
        $this->assertSame('pending_inspection', $this->row($row->reference)->status);
        $this->check($row, ['agreed_price' => '150', 'price_agreed' => 1])->assertSessionHasNoErrors();
        $now = $this->row($row->reference);
        $this->assertSame(['payment_due', 5000], [$now->status, (int) $now->total_pence]);
        $this->assertFalse(RaExchangePayouts::has($now));
        $this->customer(['action' => 'exchange_status', 'ref' => $row->reference, 'email' => 'person@example.test'])->assertOk()
            ->assertJsonPath('net_pence', 5000)->assertJsonPath('trade_pence', 15000)->assertJsonPath('quoted_pence', 25000)->assertJsonPath('choice', 'pay_at_store');
        $this->staff($now, 'settle_exchange', ['confirmed' => true, 'counter_method' => 'card_recorded'])->assertSessionHasNoErrors();
        $this->assertSame(15000, (int) DB::table('ra_phone_batches')->sum('cost_pence'));
        // Worth more than the purchase: staff ask how the customer wants to be paid.
        DB::table('ra_serial_units')->delete();
        $row = $this->row($this->customer($this->order(1000))->json('ref'));
        $more = ['agreed_price' => '210.50', 'price_agreed' => 1];
        $this->check($row, $more)->assertSessionHasErrors('exchange');
        $this->check($row, $more + ['receive_by' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('payout_due', $this->row($row->reference)->status);
        $this->staff($row, 'settle_exchange', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame(1050, (int) DB::table('ra_account_money')->where('direction', 'out')->sum('pence'));
    }

    public function test_staff_can_finish_after_the_switch_goes_off(): void
    {
        $row = $this->row($this->customer($this->order(-5000, 'cash'))->json('ref'));
        config(['ra_exchange.shops' => '0']);
        $this->customer($this->order(-5000, 'cash'))->assertStatus(422);
        $this->check($row)->assertSessionHasNoErrors();
        $this->staff($row, 'settle_exchange', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame('settled', $this->row($row->reference)->status);
    }

    /** Fake Stripe. The money goes to this shop's own reviewed account or nowhere. */
    private function live(string &$merchant, array &$session): void
    {
        config(['ra_stripe.mode' => 'live', 'ra_stripe.live_enabled' => true, 'ra_stripe.website_checkout' => true, 'ra_stripe.checkout_enabled' => true,
            'ra_quick_models.targets' => 'testweb.phonelabs.co.uk,'.self::HOST, 'ra_quick_models.checkout_sites' => [self::HOST => [self::SHOP, self::BRANCH]], 'ra_postcode.local_enabled' => true, 'ra_postcode.local_shops' => '3,19', 'ra_postcode.collection_payment_enabled' => true,
            'ra_postcode.phonelabs_live_elements_account' => 'acct_merchant3',
            'ra_postcode.reviewed_merchants' => [19 => ['account' => 'acct_merchant19', 'pk_sha256' => hash('sha256', 'pk_live_fixture19'), 'business_sha256' => hash('sha256', 'Sample Shop')]]]);
        $now = ['created_at' => now(), 'updated_at' => now(), 'ra_shop_id' => self::SHOP];
        DB::table('ra_stripe_settings')->insert(['mode' => 'live', 'enabled' => true, 'publishable_key' => 'pk_live_fixture19', 'secret_key_encrypted' => Crypt::encryptString('sk_live_fixture19')] + $now);
        DB::table('ra_payment_method_settings')->insert(['mode' => 'live', 'method' => 'card', 'enabled' => 1] + $now);
        DB::table('ra_workflow_payment_methods')->insert(['workflow' => 'buy', 'method' => 'card', 'allowed' => 1] + $now);
        $client = \Mockery::mock(\Stripe\StripeClient::class);
        $client->accounts = \Mockery::mock();
        $client->accounts->shouldReceive('retrieve')->andReturnUsing(function () use (&$merchant) {
            return \Stripe\Account::constructFrom(['id' => $merchant, 'country' => 'GB', 'charges_enabled' => true, 'business_profile' => ['name' => 'Sample Shop'],
                'capabilities' => ['card_payments' => 'active', 'klarna_payments' => 'active']]);
        });
        $sessions = \Mockery::mock();
        $sessions->shouldReceive('create')->andReturnUsing(function ($params, $opts) use (&$session) {
            $this->assertSame(['enabled'=>false], $params['adaptive_pricing'] ?? null);
            $this->assertSame('gbp', $params['line_items'][0]['price_data']['currency']);
            $this->assertStringStartsWith('exchange-live-19-', $opts['idempotency_key']);
            $this->assertSame(['acct_merchant19', self::HOST], [$params['metadata']['account'], $params['metadata']['host']]);
            $this->assertStringStartsWith('https://'.self::HOST.'/#/status?exchange=', $params['success_url']);
            return \Stripe\Checkout\Session::constructFrom($session = ['id' => 'cs_live_Fixture19', 'object' => 'checkout.session', 'mode' => 'payment', 'livemode' => true,
                'status' => 'open', 'payment_status' => 'unpaid', 'amount_total' => $params['line_items'][0]['price_data']['unit_amount'], 'currency' => 'gbp',
                'client_reference_id' => $params['client_reference_id'], 'metadata' => $params['metadata'], 'url' => 'https://checkout.stripe.com/c/pay/cs_live_Fixture19']);
        });
        $sessions->shouldReceive('retrieve')->andReturnUsing(function () use (&$session) { return \Stripe\Checkout\Session::constructFrom($session); });
        $client->checkout = (object) ['sessions' => $sessions];
        $this->partialMock(\App\Services\RaStripePaymentService::class, function ($m) use ($client) {
            $m->shouldReceive('localReadiness')->andReturn(['available' => true]);
            $m->shouldReceive('clientForShop')->with(self::SHOP, 'live')->andReturn($client);
        });
    }

    public function test_klarna_is_checked_again_after_inspection_changes_the_balance(): void
    {
        $merchant = 'acct_merchant19';
        $session = [];
        $this->live($merchant, $session);
        $now = ['created_at' => now(), 'updated_at' => now(), 'ra_shop_id' => self::SHOP, 'method' => 'klarna'];
        DB::table('ra_payment_method_settings')->insert(['mode' => 'live', 'enabled' => 1] + $now);
        DB::table('ra_workflow_payment_methods')->insert(['workflow' => 'buy', 'allowed' => 1] + $now);
        $this->customer($this->order(99, 'klarna'))->assertStatus(422);
        $ref = $this->customer($this->order(100, 'klarna'))->assertOk()->json('ref');
        $this->check($this->row($ref), ['agreed_price' => '199.01', 'price_agreed' => 1])->assertSessionHasErrors();
        $this->assertSame('pending_inspection', $this->row($ref)->status);
        $this->assertSame([], $session);
    }

    public function test_online_balance_uses_only_the_shops_own_reviewed_account(): void
    {
        $merchant = 'acct_merchant19';
        $session = [];
        $this->live($merchant, $session);
        $reviewed = config('ra_postcode.reviewed_merchants');
        config(['ra_postcode.reviewed_merchants' => []]); // no reviewed account: nothing online is offered
        $this->customer($this->order(11000, 'card'))->assertStatus(422);
        config(['ra_postcode.reviewed_merchants' => $reviewed]);
        $ref = $this->customer($this->order(11000, 'card'))->assertOk()->json('ref');
        $pay = ['action' => 'exchange_pay', 'ref' => $ref, 'email' => 'person@example.test'];
        $this->customer($pay)->assertStatus(422); // not before the check
        $row = $this->row($ref);
        $this->check($row, ['agreed_price' => '80', 'price_agreed' => 1])->assertSessionHasNoErrors();
        $merchant = 'acct_merchant3';
        $this->customer($pay)->assertStatus(422);
        $this->assertSame([], $session);
        $merchant = 'acct_merchant19';
        $this->customer($pay)->assertOk()->assertJsonPath('payUrl', 'https://checkout.stripe.com/c/pay/cs_live_Fixture19');
        $this->assertSame(12000, $session['amount_total']); // the price agreed at the check
        $session = ['status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => ['object' => 'payment_intent', 'id' => 'pi_Fixture19', 'status' => 'succeeded', 'amount' => 12000,
            'amount_received' => 12000, 'livemode' => true, 'currency' => 'gbp', 'metadata' => $session['metadata'], 'latest_charge' => ['object' => 'charge', 'id' => 'ch_Fixture19',
                'payment_intent' => 'pi_Fixture19', 'livemode' => true, 'amount' => 12000, 'amount_captured' => 12000, 'currency' => 'gbp', 'paid' => true, 'captured' => true,
                'status' => 'succeeded', 'refunded' => false, 'amount_refunded' => 0, 'disputed' => false]]] + $session;
        // Followed up with both switches off, then settled once.
        config(['ra_exchange.shops' => '0']);
        $this->assertSame(1, app(RaExchangeCheckout::class)->sweep()['verified']);
        for ($i = 0; $i < 2; $i++) $this->staff($row, 'settle_exchange', ['confirmed' => true])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ra_sales')->count());
        $this->assertSame(12000, (int) DB::table('ra_payments')->where('method', 'card_recorded')->sum('amount_pence'));
    }

    public function test_browser_journeys(): void
    {
        if (!getenv('RA_EXCHANGE_BROWSER')) $this->markTestSkipped('Set RA_EXCHANGE_BROWSER=1 with Playwright and Chromium installed.');
        config(['ra_quick_models.all_testwebs' => true, 'ra_quick_models.full_name' => true, 'ra_website_home.repair_modes_enabled' => true]);
        $process = proc_open(['node', base_path('tests/browser/buy-sell-checkout.cjs')], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
        try {
            foreach (['desktop', 'phone'] as $size) foreach (['buy', 'sell'] as $start) foreach ([11000, -5000, 0] as $net) {
                DB::table('ra_stocks')->update(['quantity' => 2]);
                $this->order($net);
                $html = $this->page()->assertOk()->getContent();
                $catalogue = $this->page('/shop-catalogue.php')->assertOk()->json();
                fwrite($pipes[0], json_encode(compact('html', 'catalogue', 'start', 'net', 'size'), JSON_THROW_ON_ERROR)."\n");
                $payload = json_decode((string) fgets($pipes[1]), true, 512, JSON_THROW_ON_ERROR);
                $response = $this->customer($payload)->assertOk()->assertJsonPath('net_pence', $net)->assertJsonPath('status', 'pending_inspection');
                $this->assertSame($net < 0, RaExchangePayouts::has($this->row($response->json('ref'))));
                fwrite($pipes[0], json_encode($response->json(), JSON_THROW_ON_ERROR)."\n");
                $this->assertSame("ok\n", fgets($pipes[1]));
            }
        } finally {
            fclose($pipes[0]);
            fclose($pipes[1]);
            proc_close($process);
        }
    }
}
