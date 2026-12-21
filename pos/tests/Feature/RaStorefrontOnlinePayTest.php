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

/**
 * Retail website checkout on the shop's own Stripe keys (owner, 21 Dec 2026). A website basket order sends the
 * customer to Stripe's hosted page; the order is marked paid only from Stripe's own answer, exactly once.
 * Synthetic shop and sample data; the Stripe client is a stub, so no network call is made.
 */
class RaStorefrontOnlinePayTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://pos-origin.phonelabsburnley.co.uk';
    private const HOST = 'www.sample-retail.example';
    private string $secret = 'test-secret-0123456789abcdef0123456789abcdef';
    private int $shop; private int $branch; private int $product; private User $owner;
    private array $created = [];
    private ?Session $retrieved = null;

    protected function setUp(): void
    {
        parent::setUp();
        RaFrontendSites::forgetInstalled();
        Mail::fake();
        $now = ['created_at' => now(), 'updated_at' => now()];
        config(['app.url' => 'https://pos.example.test', 'ra_stripe.mode' => 'test', 'ra_stripe.checkout_enabled' => true,
            'ra_financial.actions_enabled' => true, 'ra_stripe.website_checkout' => true]);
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
            $test->created[] = [$params, $opts];
            return Session::constructFrom(['id' => 'cs_test_web'.count($test->created), 'object' => 'checkout.session', 'status' => 'open',
                'payment_status' => 'unpaid', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_web'.count($test->created)]);
        });
        $sessions->shouldReceive('retrieve')->andReturnUsing(fn () => $test->retrieved);
        $client = Mockery::mock(StripeClient::class);
        $client->checkout = (object) ['sessions' => $sessions];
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

    private function back(string $query): \Illuminate\Testing\TestResponse
    {
        $uri = '/shop-paid.php?'.$query;
        $res = $this->withHeaders($this->signed('GET', $uri))->get(self::ORIGIN.$uri);
        $this->flushHeaders();
        $this->app['url']->forceRootUrl(config('app.url'));
        return $res;
    }

    private function row(string $ref): object
    {
        return DB::table('ra_storefront_requests')->where('reference', $ref)->first();
    }

    private function paidSession(object $row, string $id = 'cs_test_web1', int $amount = 2400): Session
    {
        return Session::constructFrom(['id' => $id, 'object' => 'checkout.session', 'mode' => 'payment', 'livemode' => false, 'currency' => 'gbp',
            'amount_total' => $amount, 'client_reference_id' => 'storefront-'.$row->id, 'status' => 'complete', 'payment_status' => 'paid',
            'payment_intent' => 'pi_test_web1', 'metadata' => ['ra_shop_id' => (string) $this->shop, 'ra_storefront_request_id' => (string) $row->id]]);
    }

    public function test_order_sends_the_customer_to_stripe_on_the_shops_own_account(): void
    {
        $res = $this->order()->assertOk();
        $this->assertSame('https://checkout.stripe.com/c/pay/cs_test_web1', $res->json('payUrl'));
        [$params, $opts] = $this->created[0];
        $this->assertArrayNotHasKey('payment_method_types', $params, 'Stripe shows the methods switched on in the shop\'s Dashboard.');
        $this->assertSame(2400, $params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('gbp', $params['line_items'][0]['price_data']['currency']);
        $this->assertStringStartsWith('https://'.self::HOST.'/shop-paid.php?ref='.$res->json('ref'), $params['success_url']);
        $row = $this->row($res->json('ref'));
        $this->assertSame((string) $row->id, $params['metadata']['ra_storefront_request_id']);
        $this->assertSame('ra-web-test-'.$this->shop.'-'.$row->id.'-1', $opts['idempotency_key']);
        $this->assertSame('pending', json_decode($row->details, true)['online_payment']['status']);
        $this->assertSame(18, (int) DB::table('ra_stocks')->where('ra_product_id', $this->product)->value('quantity'), 'Stock is reserved as for any website order.');
    }

    public function test_switch_off_keeps_the_pay_at_store_order(): void
    {
        config(['ra_stripe.website_checkout' => false]);
        $res = $this->order()->assertOk();
        $this->assertNull($res->json('payUrl'));
        $this->assertSame([], $this->created);
        $this->assertSame('pending', $this->row($res->json('ref'))->status);
    }

    public function test_no_stripe_method_for_buy_means_no_online_payment(): void
    {
        DB::table('ra_workflow_payment_methods')->where('ra_shop_id', $this->shop)->update(['allowed' => 0]);
        $this->assertNull($this->order()->assertOk()->json('payUrl'));
        $this->assertSame([], $this->created);
    }

    public function test_return_from_stripe_marks_the_order_paid_once(): void
    {
        $ref = $this->order()->json('ref');
        $row = $this->row($ref);
        $this->retrieved = $this->paidSession($row);
        $this->back('ref='.$ref.'&session_id=cs_test_web1')->assertOk()->assertSee('Payment received');
        $op = json_decode($this->row($ref)->details, true)['online_payment'];
        $this->assertSame(['paid', 'pi_test_web1', 2400], [$op['status'], $op['payment_intent'], $op['amount_pence']]);
        // Refresh, then the webhook path: still one record of the payment.
        $this->back('ref='.$ref.'&session_id=cs_test_web1')->assertOk()->assertSee('Payment received');
        $this->assertSame('paid', app(RaStorefrontOnlinePay::class)->confirm($this->shop, 'cs_test_web1'));
        $this->assertSame(1, DB::table('ra_audit_logs')->where('action', 'storefront.paid_online')->count());
    }

    public function test_unpaid_wrong_amount_or_other_session_never_marks_paid(): void
    {
        $ref = $this->order()->json('ref');
        $row = $this->row($ref);
        $this->retrieved = $this->paidSession($row, 'cs_test_web1', 100);
        $this->back('ref='.$ref.'&session_id=cs_test_web1')->assertOk()->assertDontSee('Payment received');
        $this->retrieved = $this->paidSession($row, 'cs_test_other');
        $this->back('ref='.$ref.'&session_id=cs_test_other')->assertOk()->assertDontSee('Payment received');
        $this->back('ref='.$ref.'&cancelled=1')->assertOk()->assertSee('pay at the store instead');
        $this->assertSame('pending', json_decode($this->row($ref)->details, true)['online_payment']['status']);
    }

    public function test_paid_order_cannot_be_cancelled_and_collects_without_taking_money(): void
    {
        $ref = $this->order()->json('ref');
        $row = $this->row($ref);
        $this->retrieved = $this->paidSession($row);
        $this->back('ref='.$ref.'&session_id=cs_test_web1');
        try {
            StorefrontRequests::review($this->row($ref), 'cancelled', $this->owner->id);
            $this->fail('A paid order must not be cancelled from the POS.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('paid online', $e->errors()['request'][0]);
        }
        $this->actingAs($this->owner)->get(route('ra.storefront.inbox'))->assertOk()->assertSee('Paid online (Stripe)');
        $this->actingAs($this->owner)->post(route('ra.storefront.update', $row->id), ['decision' => 'complete_collection', 'payment_received' => 1,
            'payment_method' => 'cash'])->assertRedirect();
        $sale = DB::table('ra_sales')->where('ra_shop_id', $this->shop)->first();
        $this->assertSame('card_recorded', $sale->payment_method, 'Recorded as card paid, whatever the counter selected.');
        $this->assertSame('collected', $this->row($ref)->status);
    }

    /** Capture outgoing mail without sending it. */
    private function captureMail(): array
    {
        $sent = new \ArrayObject();
        DB::table('ra_feature_entitlements')->insertOrIgnore(['plan_id' => \App\Support\RaShopFeatures::DEFAULT_PLAN, 'feature' => 'website-customer-receipts']);
        Mail::swap(new \Illuminate\Mail\MailManager($this->app));
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.transport' => 'smtp', 'mail.from.address' => 'shop@example.test']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($e) use ($sent) {
            $sent[] = ['subject' => $e->message->getSubject(), 'text' => (string) $e->message->getTextBody(), 'html' => (string) $e->message->getHtmlBody()];
            return false;
        });
        return [$sent];
    }

    public function test_emails_never_say_pay_at_the_store_for_an_order_paid_online(): void
    {
        [$sent] = $this->captureMail();
        $ref = $this->order()->json('ref');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Total to pay: £24.00', $sent[0]['text']);
        $this->assertStringContainsString('Complete your payment on the secure payment page', $sent[0]['text']);
        $this->assertStringNotContainsString('Balance to pay at the store', $sent[0]['text']);

        $this->retrieved = $this->paidSession($this->row($ref));
        $this->back('ref='.$ref.'&session_id=cs_test_web1')->assertSee('Payment received');
        $this->back('ref='.$ref.'&session_id=cs_test_web1');
        app(RaStorefrontOnlinePay::class)->confirm($this->shop, 'cs_test_web1');
        $this->assertCount(2, $sent, 'One payment email, however often the payment is confirmed.');
        $this->assertStringContainsString('Payment received for order '.$ref, $sent[1]['subject']);
        $this->assertStringContainsString('Paid online: £24.00', $sent[1]['text']);
        $this->assertStringContainsString('Your payment has been received.', $sent[1]['html']);
        foreach ([$sent[1]['text'], $sent[1]['html']] as $body) $this->assertStringNotContainsString('pay at the store', $body);
        $this->assertSame('accepted', $this->row($ref)->email_state, 'The first email keeps its own state.');
    }

    public function test_without_online_checkout_the_email_is_unchanged(): void
    {
        config(['ra_stripe.website_checkout' => false]);
        [$sent] = $this->captureMail();
        $this->order();
        $this->assertStringContainsString('Balance to pay at the store: £24.00', $sent[0]['text']);
        $this->assertStringNotContainsString('secure payment page', $sent[0]['text']);
    }

    public function test_unknown_reference_is_not_found(): void
    {
        $this->back('ref=ORD-000000000000&session_id=cs_test_web1')->assertNotFound();
    }
}
