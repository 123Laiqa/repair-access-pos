<?php

namespace Tests\Feature;

use App\Models\RaShop;
use App\Models\User;
use App\Services\RaPlatformStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformStoreTest extends TestCase
{
    use RefreshDatabase;

    private array $captured = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        RaPlatformStore::$stripeFactory = function () use ($test) {
            $sessions = new class($test) {
                public function __construct(private $test) {}
                public function create(array $params) { $this->test->capture($params); return (object) ['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/cs_test_1']; }
            };
            return (object) ['checkout' => (object) ['sessions' => $sessions]];
        };
    }

    protected function tearDown(): void
    {
        RaPlatformStore::$stripeFactory = null;
        parent::tearDown();
    }

    public function capture(array $p): void { $this->captured = $p; }

    private function owner(): User
    {
        $shop = RaShop::create(['name' => 'Store Shop', 'slug' => 'store', 'contact_email' => 'store@example.test', 'status' => 'approved']);
        return User::create(['name' => 'O', 'email' => 'o@store.test', 'password' => 'example-secure-password-1234', 'ra_shop_id' => $shop->id, 'ra_role' => 'owner', 'ra_status' => 'active']);
    }

    private function admin(): User
    {
        return User::create(['name' => 'A', 'email' => 'a@store.test', 'password' => 'example-secure-password-1234', 'ra_role' => 'super_admin', 'ra_status' => 'active']);
    }

    public function test_super_admin_sets_prices_and_shop_buys_with_setup_plus_yearly_fee(): void
    {
        $product = DB::table('ra_platform_products')->where('code', 'retail_website')->first();
        $this->actingAs($this->admin())->post(route('ra.admin.store.update', $product->id), ['name' => 'Retail website', 'setup_fee' => '499.00', 'annual_fee' => '199.00', 'active' => 1])
            ->assertRedirect();
        $owner = $this->owner();
        $this->actingAs($owner)->get(route('ra.store'))->assertOk()->assertSee('Retail website')->assertSee('£499.00')->assertDontSee('Trade parts app');
        $this->actingAs($owner)->post(route('ra.store.buy', $product->id))->assertRedirect('https://checkout.stripe.test/cs_test_1');
        $this->assertSame('subscription', $this->captured['mode']);
        $this->assertSame(19900, $this->captured['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('year', $this->captured['line_items'][0]['price_data']['recurring']['interval']);
        $this->assertSame(49900, $this->captured['line_items'][1]['price_data']['unit_amount']);
        $this->assertArrayNotHasKey('recurring', $this->captured['line_items'][1]['price_data']);

        $sub = DB::table('ra_platform_subscriptions')->first();
        $this->assertSame('pending', $sub->status);
        app(RaPlatformStore::class)->handle('checkout.session.completed', ['id' => 'cs_test_1', 'payment_status' => 'paid', 'subscription' => 'sub_1', 'customer' => 'cus_1',
            'metadata' => ['ra_platform_subscription_id' => (string) $sub->id]]);
        $this->assertSame('active', DB::table('ra_platform_subscriptions')->value('status'));
        $this->actingAs($owner)->post(route('ra.store.buy', $product->id))->assertSessionHasErrors('store');

        app(RaPlatformStore::class)->handle('invoice.payment_failed', ['subscription' => 'sub_1']);
        $this->assertSame('past_due', DB::table('ra_platform_subscriptions')->value('status'));
        app(RaPlatformStore::class)->handle('customer.subscription.deleted', ['id' => 'sub_1']);
        $this->assertSame('cancelled', DB::table('ra_platform_subscriptions')->value('status'));
    }

    public function test_unpaid_or_mismatched_sessions_do_not_activate(): void
    {
        $product = DB::table('ra_platform_products')->first();
        DB::table('ra_platform_products')->where('id', $product->id)->update(['active' => 1, 'annual_fee_pence' => 1000]);
        $this->actingAs($this->owner())->post(route('ra.store.buy', $product->id));
        $sub = DB::table('ra_platform_subscriptions')->first();
        app(RaPlatformStore::class)->handle('checkout.session.completed', ['id' => 'cs_other', 'payment_status' => 'paid', 'metadata' => ['ra_platform_subscription_id' => (string) $sub->id]]);
        app(RaPlatformStore::class)->handle('checkout.session.completed', ['id' => 'cs_test_1', 'payment_status' => 'unpaid', 'metadata' => ['ra_platform_subscription_id' => (string) $sub->id]]);
        $this->assertSame('pending', DB::table('ra_platform_subscriptions')->value('status'));
    }

    public function test_webhook_rejects_bad_signatures_and_only_super_admin_sets_prices(): void
    {
        config(['services.platform_stripe.webhook_secret' => 'whsec_test']);
        $this->postJson(route('ra.store.webhook'), ['type' => 'checkout.session.completed'], ['Stripe-Signature' => 't=1,v1=bad'])->assertStatus(400);
        $this->actingAs($this->owner())->get(route('ra.admin.store'))->assertForbidden();
    }

    public function test_trade_and_both_shops_see_matching_products(): void
    {
        DB::table('ra_platform_products')->update(['active' => 1, 'annual_fee_pence' => 1000]);
        $owner = $this->owner();
        DB::table('ra_shops')->where('id', $owner->ra_shop_id)->update(['business_mode' => 'trade']);
        $this->actingAs($owner)->get(route('ra.store'))->assertSee('Trade parts app')->assertDontSee('Retail customer app');
        $retail = DB::table('ra_platform_products')->where('code', 'retail_app')->value('id');
        $this->actingAs($owner)->post(route('ra.store.buy', $retail))->assertSessionHasErrors('store');
        DB::table('ra_shops')->where('id', $owner->ra_shop_id)->update(['business_mode' => 'both']);
        $this->actingAs($owner)->get(route('ra.store'))->assertSee('Trade parts app')->assertSee('Retail customer app');
    }

    public function test_registration_records_how_the_shop_sells(): void
    {
        $this->post(route('ra.register.submit'), ['shop_name' => 'Trade Co', 'name' => 'T', 'email' => 'trade@example.test', 'password' => 'a-long-password-123',
            'password_confirmation' => 'a-long-password-123', 'business_mode' => 'both'])->assertRedirect();
        $this->assertSame('both', DB::table('ra_shops')->where('name', 'Trade Co')->value('business_mode'));
    }
}
